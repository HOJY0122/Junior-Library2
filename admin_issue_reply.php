<?php

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';
require_once 'includes/id_generator.php';
require_once 'includes/icons.php';

requireLogin();

if ($_SESSION['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

/*
|--------------------------------------------------------------------------
| Reply to a Facility Issue
|--------------------------------------------------------------------------
| admin_issue_reply.php?id=FI00001
|
| Opened from the "Reply" button on admin_facility_issues.php.
| The Admin sees the full report (with photos), then writes / edits the
| reply, sets the issue status and can attach up to 3 photos.
*/

$pageTitle = 'Reply to Issue';

$issueId = trim($_GET['id'] ?? $_POST['issue_id'] ?? '');

if ($issueId === '') {
    setError('Issue report not found.');
    redirect('admin_facility_issues.php');
}


/**
 * Turn a multiple file input (name="reply_images[]") into up to 3 saved
 * image paths. Empty slots are null.
 */
function uploadMultipleImages(?array $fileArray, string $folder, int $max = 3): array
{
    $uploaded = [null, null, null];

    if (!$fileArray || !is_array($fileArray['name'])) {
        return $uploaded;
    }

    $count = min(count($fileArray['name']), $max);

    for ($i = 0; $i < $count; $i++) {
        if ($fileArray['error'][$i] === UPLOAD_ERR_OK) {
            $uploaded[$i] = uploadImage([
                'name'     => $fileArray['name'][$i],
                'type'     => $fileArray['type'][$i],
                'tmp_name' => $fileArray['tmp_name'][$i],
                'error'    => $fileArray['error'][$i],
                'size'     => $fileArray['size'][$i],
            ], $folder);
        }
    }

    return $uploaded;
}


/*
|--------------------------------------------------------------------------
| Save the reply
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $issueStatus = $_POST['issue_status'] ?? '';
    $adminReply  = trim($_POST['admin_reply'] ?? '');

    $allowedStatuses = ['Pending', 'In Progress', 'Resolved'];

    try {

        if (!in_array($issueStatus, $allowedStatuses, true)) {
            throw new Exception('Invalid issue status.');
        }

        if ($adminReply === '') {
            throw new Exception('Please enter a reply message.');
        }

        if (mb_strlen($adminReply) > 2000) {
            throw new Exception('Reply cannot exceed 2000 characters.');
        }

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT issue_id FROM Facility_Issue WHERE issue_id = ? FOR UPDATE");
        $stmt->execute([$issueId]);

        if (!$stmt->fetch()) {
            throw new Exception('Issue report not found.');
        }

        $stmt = $pdo->prepare("
            SELECT reply_id, reply_image_file, reply_image_file_2, reply_image_file_3
            FROM Reply_Facility_Issue
            WHERE issue_id = ?
            LIMIT 1
        ");
        $stmt->execute([$issueId]);
        $existingReply = $stmt->fetch(PDO::FETCH_ASSOC);

        [$newImg1, $newImg2, $newImg3] = uploadMultipleImages($_FILES['reply_images'] ?? null, 'replies', 3);

        $hasNewPhotos = ($newImg1 !== null || $newImg2 !== null || $newImg3 !== null);

        if ($existingReply) {

            // New photos replace the old ones; no new photos keeps the old ones.
            if ($hasNewPhotos) {
                deleteUploadedImage($existingReply['reply_image_file']);
                deleteUploadedImage($existingReply['reply_image_file_2']);
                deleteUploadedImage($existingReply['reply_image_file_3']);

                $finalImgs = [$newImg1, $newImg2, $newImg3];
            } else {
                $finalImgs = [
                    $existingReply['reply_image_file'],
                    $existingReply['reply_image_file_2'],
                    $existingReply['reply_image_file_3'],
                ];
            }

            $stmt = $pdo->prepare("
                UPDATE Reply_Facility_Issue
                SET admin_reply_message = ?,
                    admin_reply_status = 1,
                    reply_image_file = ?,
                    reply_image_file_2 = ?,
                    reply_image_file_3 = ?,
                    reply_date = CURDATE()
                WHERE reply_id = ?
            ");
            $stmt->execute([$adminReply, $finalImgs[0], $finalImgs[1], $finalImgs[2], $existingReply['reply_id']]);

        } else {

            $replyId = generateReplyId($pdo);

            $stmt = $pdo->prepare("
                INSERT INTO Reply_Facility_Issue
                (reply_id, issue_id, admin_reply_message, admin_reply_status, reply_image_file, reply_image_file_2, reply_image_file_3, reply_date)
                VALUES (?, ?, ?, 1, ?, ?, ?, CURDATE())
            ");
            $stmt->execute([$replyId, $issueId, $adminReply, $newImg1, $newImg2, $newImg3]);
        }

        $stmt = $pdo->prepare("UPDATE Facility_Issue SET issue_status = ? WHERE issue_id = ?");
        $stmt->execute([$issueStatus, $issueId]);

        $pdo->commit();

        setSuccess('Reply saved for issue ' . $issueId . '. Status: ' . $issueStatus . '.');
        redirect('admin_facility_issues.php');

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Issue reply error: ' . $e->getMessage());

        setError($e instanceof PDOException
            ? 'Database error. Unable to save the reply.'
            : $e->getMessage());

        redirect('admin_issue_reply.php?id=' . urlencode($issueId));
    }
}


/*
|--------------------------------------------------------------------------
| Load the issue and any existing reply
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        i.*,
        u.full_name,
        u.email,
        f.facility_name,
        f.location,
        r.reply_id,
        r.admin_reply_message,
        r.reply_image_file,
        r.reply_image_file_2,
        r.reply_image_file_3,
        r.reply_date
    FROM Facility_Issue i
    INNER JOIN `User` u ON i.user_id = u.user_id
    INNER JOIN Facility f ON i.facility_id = f.facility_id
    LEFT JOIN Reply_Facility_Issue r ON i.issue_id = r.issue_id
    WHERE i.issue_id = ?
    LIMIT 1
");
$stmt->execute([$issueId]);
$issue = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$issue) {
    setError('Issue report not found.');
    redirect('admin_facility_issues.php');
}

$issuePhotos = recordPhotos($issue, 'issue_image_file');
$replyPhotos = recordPhotos($issue, 'reply_image_file');
$hasReply    = !empty($issue['reply_id']);

$pageTitle = ($hasReply ? 'Edit Reply' : 'Reply') . ' - Issue ' . $issue['issue_id'];

require_once 'includes/header.php';

?>

<a href="admin_facility_issues.php" class="page-back">&larr; Back to Facility Issues</a>

<div class="page-header">
    <h1><?= $hasReply ? 'Edit Reply' : 'Reply to Issue' ?> <?= e($issue['issue_id']) ?></h1>
    <p>Read the report, then reply to the user and update the issue status.</p>
</div>

<?php showMessage(); ?>

<section class="content-section">

    <h2>Issue Report</h2>

    <dl class="detail-grid">
        <dt>Reported by</dt>
        <dd><?= e($issue['full_name']) ?> <small>(<?= e($issue['email']) ?>)</small></dd>

        <dt>Facility</dt>
        <dd><?= e($issue['facility_name']) ?> <small>· <?= e($issue['location']) ?></small></dd>

        <dt>Report Date</dt>
        <dd><?= e(formatDate($issue['report_date'])) ?></dd>

        <dt>Current Status</dt>
        <dd><span class="status-badge"><?= e($issue['issue_status']) ?></span></dd>

        <dt>Description</dt>
        <dd><p><?= e($issue['issue_description']) ?></p></dd>

        <dt>Photos</dt>
        <dd>
            <?php if ($issuePhotos): ?>
                <span class="thumb-stack">
                    <?php foreach ($issuePhotos as $i => $photo): ?>
                        <button type="button" class="thumb"
                                data-gallery="<?= e(json_encode($issuePhotos)) ?>"
                                data-gallery-start="<?= $i ?>"
                                data-gallery-title="Issue <?= e($issue['issue_id']) ?>"
                                aria-label="View issue photo <?= $i + 1 ?>">
                            <img src="<?= e($photo) ?>" alt="">
                        </button>
                    <?php endforeach; ?>
                </span>
            <?php else: ?>
                <small>No photos attached.</small>
            <?php endif; ?>
        </dd>
    </dl>

    <?php if ($hasReply): ?>
        <h3 style="margin-top:22px;">Current Reply</h3>
        <div class="reply-thread">
            <p><?= e($issue['admin_reply_message']) ?></p>
            <small>Replied on <?= e(formatDate($issue['reply_date'])) ?></small>
            <?php if ($replyPhotos): ?>
                <div class="thumb-stack" style="margin-top:8px;">
                    <?php foreach ($replyPhotos as $i => $photo): ?>
                        <button type="button" class="thumb"
                                data-gallery="<?= e(json_encode($replyPhotos)) ?>"
                                data-gallery-start="<?= $i ?>"
                                data-gallery-title="Reply photos"
                                aria-label="View reply photo <?= $i + 1 ?>">
                            <img src="<?= e($photo) ?>" alt="">
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</section>

<section class="content-section">

    <h2><?= $hasReply ? 'Update Reply' : 'Write a Reply' ?></h2>

    <form method="POST"
          action="admin_issue_reply.php?id=<?= e(urlencode($issue['issue_id'])) ?>"
          enctype="multipart/form-data">

        <?= csrfField() ?>

        <input type="hidden" name="issue_id" value="<?= e($issue['issue_id']) ?>">

        <div class="form-group">
            <label for="issue_status">Issue Status</label>
            <select id="issue_status" name="issue_status" required>
                <?php foreach (['Pending', 'In Progress', 'Resolved'] as $status): ?>
                    <option value="<?= e($status) ?>" <?= $issue['issue_status'] === $status ? 'selected' : '' ?>>
                        <?= e($status) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="admin_reply">Reply Message</label>
            <textarea id="admin_reply"
                      name="admin_reply"
                      rows="6"
                      maxlength="2000"
                      placeholder="Write your reply to the user..."
                      required><?= e($issue['admin_reply_message'] ?? '') ?></textarea>
            <small><span data-reply-count>0</span> / 2000 characters</small>
        </div>

        <div class="form-group">
            <label>Photos (optional, max 3)</label>
            <input type="file"
                   id="reply_images"
                   name="reply_images[]"
                   accept="image/*"
                   multiple
                   style="display:none;">
            <button type="button" class="btn btn-outline" data-pick-photos>
                <?= icon('camera') ?> <span>Choose Photos (<b data-photo-count>0</b>/3)</span>
            </button>
            <div class="thumb-stack" data-photo-preview style="display:flex;flex-wrap:wrap;margin-top:10px;"></div>
            <?php if ($replyPhotos): ?>
                <small>Choosing new photos will replace the current reply photos.</small>
            <?php endif; ?>
        </div>

        <div class="pay-actions">
            <button type="submit" class="btn btn-primary">
                <?= $hasReply ? 'Update Reply' : 'Send Reply' ?>
            </button>
            <a href="admin_facility_issues.php" class="btn btn-secondary">Cancel</a>
        </div>

    </form>

</section>

<script>
(function () {
    // Character counter
    const text  = document.getElementById('admin_reply');
    const count = document.querySelector('[data-reply-count]');
    const updateCount = () => { count.textContent = text.value.length; };
    text.addEventListener('input', updateCount);
    updateCount();

    // Photo picker: up to 3 photos, each can be removed before sending.
    const MAX     = 3;
    const input   = document.getElementById('reply_images');
    const pick    = document.querySelector('[data-pick-photos]');
    const counter = document.querySelector('[data-photo-count]');
    const preview = document.querySelector('[data-photo-preview]');
    let queue     = new DataTransfer();

    pick.addEventListener('click', () => input.click());

    input.addEventListener('change', () => {
        const chosen = Array.from(input.files);
        chosen.forEach((file) => {
            if (queue.files.length < MAX && file.type.startsWith('image/')) {
                queue.items.add(file);
            }
        });
        if (queue.files.length >= MAX && chosen.length > 0) {
            pick.title = 'Maximum ' + MAX + ' photos.';
        }
        render();
    });

    function render() {
        input.files = queue.files;
        counter.textContent = queue.files.length;
        pick.disabled = queue.files.length >= MAX;
        preview.innerHTML = '';

        Array.from(queue.files).forEach((file, i) => {
            const box = document.createElement('span');
            box.className = 'thumb';
            box.style.position = 'relative';
            box.style.overflow = 'visible';
            box.style.cursor = 'default';

            const img = document.createElement('img');
            img.src = URL.createObjectURL(file);
            img.alt = '';
            img.style.borderRadius = '8px';

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.textContent = '×';
            remove.setAttribute('aria-label', 'Remove photo ' + (i + 1));
            remove.style.cssText = 'position:absolute;top:-7px;right:-7px;width:20px;height:20px;border:0;border-radius:50%;background:#d64045;color:#fff;font-size:13px;line-height:1;cursor:pointer;';
            remove.addEventListener('click', () => {
                const next = new DataTransfer();
                Array.from(queue.files).forEach((f, j) => { if (j !== i) next.items.add(f); });
                queue = next;
                render();
            });

            box.appendChild(img);
            box.appendChild(remove);
            preview.appendChild(box);
        });
    }
})();
</script>

<?php require_once 'includes/footer.php'; ?>
