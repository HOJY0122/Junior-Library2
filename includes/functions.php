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

