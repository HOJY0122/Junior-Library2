<?php

// Load authentication functions
require_once __DIR__ . '/id_generator.php';
require_once __DIR__ . '/auth.php';

//Display success and error messages.
if (!function_exists('showMessage')) {
    function showMessage(): void
    {
        if (isset($_SESSION['success'])) {
            echo '<div class="alert alert-success">';
            echo e($_SESSION['success']);
            echo '</div>';

            unset($_SESSION['success']);
        }

        if (isset($_SESSION['error'])) {
            echo '<div class="alert alert-danger">';
            echo e($_SESSION['error']);
            echo '</div>';

            unset($_SESSION['error']);
        }
    }
}

//Set success message.
if (!function_exists('setSuccess')) {
    function setSuccess(string $message): void
    {
        $_SESSION['success'] = $message;
    }
}

//Set error message.

if (!function_exists('setError')) {
    function setError(string $message): void
    {
        $_SESSION['error'] = $message;
    }
}

//Validate email address.

if (!function_exists('isValidEmail')) {
    function isValidEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}

//Format date.
if (!function_exists('formatDate')) {
    function formatDate($date): string
    {
        if (empty($date)) {
            return '-';
        }

        $timestamp = strtotime($date);

        if ($timestamp === false) {
            return '-';
        }

        return date('d M Y', $timestamp);
    }
}

//Format Malaysian Ringgit.
if (!function_exists('formatCurrency')) {
    function formatCurrency($amount): string
    {
        return 'RM ' . number_format((float)$amount, 2);
    }
}


/**
 * Read a setting from config/app.php.
 * Example: appConfig('penalty_per_day')  -> 1.00
 *          appConfig('loan_days')['Student'] -> 5
 */
if (!function_exists('appConfig')) {
    function appConfig(string $key, $default = null)
    {
        static $config = null;

        if ($config === null) {
            $config = require __DIR__ . '/../config/app.php';
        }

        return $config[$key] ?? $default;
    }
}

//Number of days a role can borrow a book for.
if (!function_exists('loanDaysForRole')) {
    function loanDaysForRole(string $role): int
    {
        $loanDays = appConfig('loan_days', []);

        return (int) ($loanDays[$role] ?? 7);
    }
}

/**
 * Handle image upload.
 * @return string|null relative path, or null if no file uploaded
 */
function uploadImage($file, $subfolder = 'facilities', $maxSizeMB = 2)
{
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('Image upload failed (error ' . $file['error'] . ').');
    }
    if ($file['size'] > $maxSizeMB * 1024 * 1024) {
        throw new Exception("Image must be smaller than {$maxSizeMB}MB.");
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    

    if (!isset($allowed[$mime])) {
        throw new Exception('Only JPG, PNG, GIF, or WEBP images are allowed.');
    }

    $filename  = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $uploadDir = __DIR__ . '/../assets/uploads/' . $subfolder . '/';

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        throw new Exception('Failed to save image.');
    }

    return 'assets/uploads/' . $subfolder . '/' . $filename;
}

function deleteUploadedImage($relativePath)
{
    if (empty($relativePath)) return;
    $full = __DIR__ . '/../' . $relativePath;
    if (is_file($full)) {
        @unlink($full);
    }
}


/**
 * The photos of a record that really exist on disk, in order.
 * e.g. recordPhotos($book, 'book_image_file') reads book_image_file,
 *      book_image_file_2 and book_image_file_3.
 */
function recordPhotos(array $row, string $prefix): array
{
    $photos = [];

    foreach ([$prefix, $prefix . '_2', $prefix . '_3'] as $column) {
        $path = $row[$column] ?? null;

        if (!empty($path) && is_file(__DIR__ . '/../' . $path)) {
            $photos[] = $path;
        }
    }

    return $photos;
}

/**
 * One clickable thumbnail (the main photo) that opens all photos in the
 * photo viewer (assets/js/script.js). Shows "+2" when there are more.
 */
function photoThumb(array $photos, string $title, string $sizeClass = 'thumb-lg'): string
{
    if (empty($photos)) {
        return '<span class="no-photo">No photo</span>';
    }

    $more = count($photos) - 1;

    return '<button type="button"'
        . ' class="thumb ' . e($sizeClass) . ($more > 0 ? ' thumb-more' : '') . '"'
        . ($more > 0 ? ' data-more="+' . $more . '"' : '')
        . ' data-gallery="' . e(json_encode(array_values($photos))) . '"'
        . ' data-gallery-title="' . e($title) . '"'
        . ' aria-label="View photos of ' . e($title) . '">'
        . '<img src="' . e($photos[0]) . '" alt="" loading="lazy">'
        . '</button>';
}

/**
 * Status of a loan as the USER sees it.
 * Books are returned at the library counter; the Admin records the return.
 *
 *   no return yet / Pending  -> On Loan (or Overdue if past the due date)
 *   On-time                  -> Returned
 *   Overdue                  -> Returned Late
 *   Damaged                  -> Damaged
 *
 * @return array [label, css class]
 */
function loanStatus(?string $returnStatus, ?string $dueDate): array
{
    if ($returnStatus === null || $returnStatus === '' || $returnStatus === 'Pending') {
        if ($dueDate !== null && date('Y-m-d') > $dueDate) {
            return ['Overdue', 'status-overdue'];
        }

        return ['On Loan', 'status-onloan'];
    }

    switch ($returnStatus) {
        case 'On-time':
            return ['Returned', 'status-available'];
        case 'Overdue':
            return ['Returned Late', 'status-overdue'];
        case 'Damaged':
            return ['Damaged', 'status-unavailable'];
        default:
            return [$returnStatus, ''];
    }
}

function loanStatusBadge(?string $returnStatus, ?string $dueDate): string
{
    [$label, $class] = loanStatus($returnStatus, $dueDate);

    return '<span class="status ' . e($class) . '">' . e($label) . '</span>';
}

/**
 * Read the 3 photo slots of a form (name="book_image_1" .. "_3", plus
 * "book_image_remove_1" .. "_3" check boxes) and work out the new photos.
 *
 * $current = the row as it is now in the database (null for a new record).
 *
 * Returns:
 *   'final' => [path1, path2, path3]  photos to save (gaps closed up, so the
 *                                      first photo is always the main one)
 *   'old'   => [...]  old files to delete AFTER the database is saved
 *   'new'   => [...]  newly uploaded files (delete them if saving fails)
 */
function handlePhotoSlots(?array $current, string $columnPrefix, string $inputName, string $folder): array
{
    $columns = [$columnPrefix, $columnPrefix . '_2', $columnPrefix . '_3'];

    $final = [];
    $old   = [];
    $new   = [];

    try {
        foreach ($columns as $i => $column) {
            $slot     = $i + 1;
            $existing = $current[$column] ?? null;
            $remove   = !empty($_POST[$inputName . '_remove_' . $slot]);
            $uploaded = uploadImage($_FILES[$inputName . '_' . $slot] ?? null, $folder);

            if ($uploaded !== null) {
                $new[]   = $uploaded;
                $final[] = $uploaded;

                if ($existing) {
                    $old[] = $existing;
                }
            } elseif ($remove) {
                if ($existing) {
                    $old[] = $existing;
                }
            } elseif ($existing) {
                $final[] = $existing;
            }
        }
    } catch (Throwable $e) {
        // One photo was invalid: throw away the ones already saved.
        foreach ($new as $path) {
            deleteUploadedImage($path);
        }

        throw $e;
    }

    return [
        'final' => array_pad($final, 3, null),
        'old'   => $old,
        'new'   => $new,
    ];
}

/**
 * The 3 photo pickers with a live preview (Add Book / Edit Book).
 */
function photoSlotsHtml(?array $current, string $columnPrefix, string $inputName, string $label = 'Photo'): string
{
    $columns = [$columnPrefix, $columnPrefix . '_2', $columnPrefix . '_3'];
    $html    = '<div class="photo-slots">';

    foreach ($columns as $i => $column) {
        $slot     = $i + 1;
        $existing = $current[$column] ?? null;
        $hasPhoto = $existing && is_file(__DIR__ . '/../' . $existing);
        $id       = $inputName . '_' . $slot;

        $html .= '<div class="photo-slot">'
            . '<span class="photo-slot-title">' . e($label) . ' ' . $slot . ($slot === 1 ? ' (Main)' : ' (Optional)') . '</span>'
            . '<div class="photo-slot-preview" data-photo-preview-for="' . e($id) . '">'
            . ($hasPhoto ? '<img src="' . e($existing) . '" alt="">' : 'No photo')
            . '</div>'
            . '<input type="file" id="' . e($id) . '" name="' . e($id) . '" accept="image/jpeg,image/png,image/gif,image/webp" aria-label="' . e($label . ' ' . $slot) . '">';

        if ($hasPhoto) {
            $html .= '<label class="photo-remove">'
                . '<input type="checkbox" name="' . e($inputName . '_remove_' . $slot) . '" value="1"> Remove this photo'
                . '</label>';
        }

        $html .= '</div>';
    }

    return $html . '</div><small>JPG, PNG, GIF or WEBP, up to 2MB each. The first photo is shown as the main photo.</small>';
}
