<?php

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';
require_once 'includes/id_generator.php';

requireLogin();

if ($_SESSION['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

$pageTitle = 'Facility Issue Management';

function uploadMultipleImages(?array $fileArray, string $folder, int $max = 3): array {
    $uploaded = [null, null, null];
    if (!$fileArray || !is_array($fileArray['name'])) {
        return $uploaded;
    }

    $count = min(count($fileArray['name']), $max);
    for ($i = 0; $i < $count; $i++) {
        if ($fileArray['error'][$i] === UPLOAD_ERR_OK) {
            $singleFile = [
                'name'     => $fileArray['name'][$i],
                'type'     => $fileArray['type'][$i],
                'tmp_name' => $fileArray['tmp_name'][$i],
                'error'    => $fileArray['error'][$i],
                'size'     => $fileArray['size'][$i],
            ];
            $uploaded[$i] = uploadImage($singleFile, $folder);
        }
    }
    return $uploaded;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        
        // UPDATE ISSUE 
        
        if ($action === 'update') {
            $issueId = trim($_POST['issue_id'] ?? '');
            $issueStatus = $_POST['issue_status'] ?? '';
            $adminReply = trim($_POST['admin_reply'] ?? '');

            $allowedStatuses = ['Pending', 'In Progress', 'Resolved'];

            if ($issueId === '' || !in_array($issueStatus, $allowedStatuses, true)) {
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
                if ($hasNewPhotos) {
                    if (!empty($existingReply['reply_image_file'])) deleteUploadedImage($existingReply['reply_image_file']);
                    if (!empty($existingReply['reply_image_file_2'])) deleteUploadedImage($existingReply['reply_image_file_2']);
                    if (!empty($existingReply['reply_image_file_3'])) deleteUploadedImage($existingReply['reply_image_file_3']);

                    $finalImg1 = $newImg1;
                    $finalImg2 = $newImg2;
                    $finalImg3 = $newImg3;
                } else {
                    $finalImg1 = $existingReply['reply_image_file'];
                    $finalImg2 = $existingReply['reply_image_file_2'];
                    $finalImg3 = $existingReply['reply_image_file_3'];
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
                $stmt->execute([$adminReply, $finalImg1, $finalImg2, $finalImg3, $existingReply['reply_id']]);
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
            setSuccess('Issue status and reply updated successfully.');
        }

        
        // DELETE ISSUE REPORT AND ALL PHOTOS
        
        elseif ($action === 'delete') {
            $issueId = trim($_POST['issue_id'] ?? '');
            if ($issueId === '') {
                throw new Exception('Invalid issue ID.');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT i.issue_image_file, i.issue_image_file_2, i.issue_image_file_3,
                       r.reply_image_file, r.reply_image_file_2, r.reply_image_file_3
                FROM Facility_Issue i
                LEFT JOIN Reply_Facility_Issue r ON i.issue_id = r.issue_id
                WHERE i.issue_id = ?
            ");
            $stmt->execute([$issueId]);
            $imgs = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$imgs) {
                throw new Exception('Issue report not found.');
            }

            foreach ($imgs as $filePath) {
                if (!empty($filePath)) {
                    deleteUploadedImage($filePath);
                }
            }

            $stmt = $pdo->prepare("DELETE FROM Reply_Facility_Issue WHERE issue_id = ?");
            $stmt->execute([$issueId]);

            $stmt = $pdo->prepare("DELETE FROM Facility_Issue WHERE issue_id = ?");
            $stmt->execute([$issueId]);

            $pdo->commit();
            setSuccess('Issue report deleted successfully.');
        } else {
            throw new Exception('Invalid action.');
        }

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException) {
            setError('Database error. Unable to complete the action.');
        } else {
            setError($e->getMessage());
        }
    }

    redirect('admin_facility_issues.php');
}

// Retrieve all issue reports
$stmt = $pdo->query("
    SELECT
        i.issue_id,
        i.user_id,
        u.full_name,
        u.email,
        i.facility_id,
        f.facility_name,
        i.issue_description,
        i.issue_image_file,
        i.issue_image_file_2,
        i.issue_image_file_3,
        i.report_date,
        i.issue_status,
        r.reply_id,
        r.admin_reply_message,
        r.admin_reply_status,
        r.reply_image_file,
        r.reply_image_file_2,
        r.reply_image_file_3,
        r.reply_date
    FROM Facility_Issue i
    INNER JOIN `User` u ON i.user_id = u.user_id
    INNER JOIN Facility f ON i.facility_id = f.facility_id
    LEFT JOIN Reply_Facility_Issue r ON i.issue_id = r.issue_id
    ORDER BY i.issue_id ASC
");

$issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalIssues = count($issues);
$pendingIssues = 0;
$inProgressIssues = 0;
$resolvedIssues = 0;

foreach ($issues as $issue) {
    if ($issue['issue_status'] === 'Pending') {
        $pendingIssues++;
    } elseif ($issue['issue_status'] === 'In Progress') {
        $inProgressIssues++;
    } elseif ($issue['issue_status'] === 'Resolved') {
        $resolvedIssues++;
    }
}

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Facility Issue Management</h1>
    <p>Review facility problems, update status, and reply to users.</p>
</div>

<?php showMessage(); ?>

<div class="dashboard-grid">
    <div class="dashboard-card">
        <h3>Total Reports</h3>
        <p class="dashboard-number"><?= e($totalIssues) ?></p>
    </div>
    <div class="dashboard-card">
        <h3>Pending</h3>
        <p class="dashboard-number"><?= e($pendingIssues) ?></p>
    </div>
    <div class="dashboard-card">
        <h3>In Progress</h3>
        <p class="dashboard-number"><?= e($inProgressIssues) ?></p>
    </div>
    <div class="dashboard-card">
        <h3>Resolved</h3>
        <p class="dashboard-number"><?= e($resolvedIssues) ?></p>
    </div>
</div>

<section class="content-section">
    <h2>All Facility Issue Reports</h2>

    <?php if (!empty($issues)): ?>

        <!-- Admin Search and Filter Bar -->
        <div style="display: flex; gap: 10px; margin-bottom: 15px; flex-wrap: wrap; background: #f8f9fa; padding: 12px; border-radius: 8px;">
            <input type="text" id="adminIssueSearch" placeholder="Search ID, user, email, facility, or description..." oninput="filterAdminIssues()" onkeydown="if(event.key==='Enter'){ event.preventDefault(); filterAdminIssues(); }" style="flex: 2; min-width: 210px; padding: 8px 12px; border: 1px solid #ccc; border-radius: 6px;">

            <select id="adminMonthFilter" onchange="filterAdminIssues()" style="flex: 1; min-width: 130px; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
                <option value="">All Months</option>
                <?php for ($m = 1; $m <= 12; $m++): $mPad = str_pad((string)$m, 2, '0', STR_PAD_LEFT); ?>
                    <option value="<?= $mPad ?>"><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                <?php endfor; ?>
            </select>

            <select id="adminYearFilter" onchange="filterAdminIssues()" style="flex: 1; min-width: 115px; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
                <option value="">All Years</option>
                <?php
                $adminYears = array_unique(array_map(fn($i) => substr($i['report_date'], 0, 4), $issues));
                rsort($adminYears);
                foreach ($adminYears as $yr): ?>
                    <option value="<?= e($yr) ?>"><?= e($yr) ?></option>
                <?php endforeach; ?>
            </select>

            <select id="adminStatusFilter" onchange="filterAdminIssues()" style="flex: 1; min-width: 140px; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
                <option value="">All Statuses</option>
                <option value="Pending">Pending</option>
                <option value="In Progress">In Progress</option>
                <option value="Resolved">Resolved</option>
            </select>

            <button type="button" class="btn btn-primary" onclick="filterAdminIssues()" style="padding: 8px 15px;">Search</button>
            <button type="button" onclick="resetAdminFilters()" style="background: #e0e0e0; color: #333; border: none; padding: 8px 14px; border-radius: 6px; cursor: pointer; font-weight: bold;">Clear</button>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Issue ID</th>
                        <th>User</th>
                        <th>Facility</th>
                        <th>Description</th>
                        <th>Issue Photos</th>
                        <th>Report Date</th>
                        <th>Status</th>
                        <th>Admin Reply</th>
                        <th>Reply Photos</th>
                        <th>Reply Date</th>
                        <th>Update</th>
                        <th>Delete</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($issues as $issue): ?>
                        <?php
                        $previewContainerId = 'reply-preview-' . preg_replace('/[^A-Za-z0-9_-]/', '', $issue['issue_id']);
                        $iYear = substr($issue['report_date'], 0, 4);
                        $iMonth = substr($issue['report_date'], 5, 2);
                        $iSearch = strtolower($issue['issue_id'] . ' ' . $issue['full_name'] . ' ' . $issue['email'] . ' ' . $issue['facility_name'] . ' ' . $issue['issue_description'] . ' ' . ($issue['admin_reply_message'] ?? ''));
                        ?>
                        <tr class="admin-issue-row"
                            data-month="<?= e($iMonth) ?>"
                            data-year="<?= e($iYear) ?>"
                            data-status="<?= e($issue['issue_status']) ?>"
                            data-search="<?= e($iSearch) ?>">

                            <td><?= e($issue['issue_id']) ?></td>

                            <td>
                                <?= e($issue['full_name']) ?><br>
                                <small><?= e($issue['email']) ?></small>
                            </td>

                            <td><?= e($issue['facility_name']) ?></td>

                            <td><?= e($issue['issue_description']) ?></td>

                            <!-- Issue Photos -->
                            <td style="min-width: 120px;">
                                <?php
                                $issueImgs = array_filter([
                                    $issue['issue_image_file'],
                                    $issue['issue_image_file_2'],
                                    $issue['issue_image_file_3']
                                ]);
                                if (!empty($issueImgs)) {
                                    $idx = 1;
                                    foreach ($issueImgs as $img) {
                                        echo '<img src="' . e($img) . '" alt="Issue Photo ' . $idx . '" onclick="openRowZoom(this)" style="max-width:50px;border-radius:4px;margin-right:3px;cursor:zoom-in;">';
                                        $idx++;
                                    }
                                } else {
                                    echo '-';
                                }
                                ?>
                            </td>

                            <td><?= e(formatDate($issue['report_date'])) ?></td>

                            <td><?= e($issue['issue_status']) ?></td>

                            <td>
                                <?php if (!empty($issue['admin_reply_message'])): ?>
                                    <?= nl2br(e($issue['admin_reply_message'])) ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>

                            <!-- Reply Photos (1-3 Zoomable) -->
                            <td style="min-width: 120px;">
                                <?php
                                $replyImgs = array_filter([
                                    $issue['reply_image_file'],
                                    $issue['reply_image_file_2'],
                                    $issue['reply_image_file_3']
                                ]);
                                if (!empty($replyImgs)) {
                                    $idx = 1;
                                    foreach ($replyImgs as $img) {
                                        echo '<img src="' . e($img) . '" alt="Reply Photo ' . $idx . '" onclick="openRowZoom(this)" style="max-width:50px;border-radius:4px;margin-right:3px;cursor:zoom-in;">';
                                        $idx++;
                                    }
                                } else {
                                    echo '-';
                                }
                                ?>
                            </td>

                            <td>
                                <?= !empty($issue['reply_date']) ? e(formatDate($issue['reply_date'])) : '-' ?>
                            </td>

                            <!-- Update Form -->
                            <td style="min-width: 280px;">
                                <form method="POST" action="admin_facility_issues.php" enctype="multipart/form-data">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="issue_id" value="<?= e($issue['issue_id']) ?>">

                                    <div style="display: flex; flex-direction: column; gap: 6px;">
                                        <select name="issue_status" required>
                                            <option value="Pending" <?= $issue['issue_status'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                            <option value="In Progress" <?= $issue['issue_status'] === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                                            <option value="Resolved" <?= $issue['issue_status'] === 'Resolved' ? 'selected' : '' ?>>Resolved</option>
                                        </select>

                                        <textarea name="admin_reply" rows="3" maxlength="2000" placeholder="Enter your reply..." required><?= e($issue['admin_reply_message'] ?? '') ?></textarea>

                                        <small><?= !empty($replyImgs) ? 'Replace Reply Photos (Max 3):' : 'Attach Photos (Max 3, Optional):' ?></small>
                                        <div>
                                            <input type="file" name="reply_images[]" accept="image/*" multiple style="display: none;" onchange="handleMultiImageSelect(this, '<?= $previewContainerId ?>', 3)">
                                            <button type="button" class="btn btn-secondary" onclick="this.previousElementSibling.click()" style="width: 100%; background: #f0f2f5; color: #1b2d45; border: 1px solid #ccc; padding: 6px 10px; border-radius: 6px; cursor: pointer;">
                                                📷 + Choose Photos (0/3)
                                            </button>
                                            <div id="<?= $previewContainerId ?>" style="display: flex; gap: 6px; margin-top: 6px; flex-wrap: wrap;"></div>
                                        </div>

                                        <button type="submit" class="btn btn-primary">Update</button>
                                    </div>
                                </form>
                            </td>

                            <!-- Delete Form -->
                            <td>
                                <form method="POST" action="admin_facility_issues.php" data-confirm="Are you sure you want to delete this issue report?" data-confirm-title="Delete Issue Report" data-confirm-ok="Delete" data-confirm-danger>
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="issue_id" value="<?= e($issue['issue_id']) ?>">
                                    <button type="submit" class="btn btn-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p id="noAdminFilteredMsg" style="display: none; color: #666; margin-top: 10px;">No issue reports match your selected filters.</p>
        </div>
    <?php else: ?>
        <p>No facility issue reports found.</p>
    <?php endif; ?>
</section>

<!-- ISSUE AND REPLY IMAGE ZOOM AND SLIDER -->
<div id="imageZoomModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.9); z-index: 9999; align-items: center; justify-content: center; user-select: none;" onclick="closeZoom()">
    <span style="position: absolute; top: 20px; right: 30px; color: white; font-size: 40px; font-weight: bold; cursor: pointer; z-index: 10001;" onclick="closeZoom()">&times;</span>
    <button type="button" id="zoomPrevBtn" onclick="changeZoomSlide(-1, event)" style="position: absolute; left: 20px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.2); color: white; border: none; border-radius: 50%; width: 50px; height: 50px; font-size: 24px; cursor: pointer; z-index: 10001;">❮</button>
    <img id="zoomedImage" src="" alt="Zoomed Image" onclick="event.stopPropagation()" style="max-width: 85%; max-height: 85%; object-fit: contain; box-shadow: 0 0 20px rgba(0,0,0,0.5); border-radius: 8px; cursor: default;">
    <button type="button" id="zoomNextBtn" onclick="changeZoomSlide(1, event)" style="position: absolute; right: 20px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.2); color: white; border: none; border-radius: 50%; width: 50px; height: 50px; font-size: 24px; cursor: pointer; z-index: 10001;">❯</button>
    <div id="zoomCounter" style="position: absolute; bottom: 20px; color: white; background: rgba(0,0,0,0.6); padding: 6px 14px; border-radius: 15px; font-size: 14px;"></div>
</div>

<script>

// FILTERS

function filterAdminIssues() {
    const searchInput = document.getElementById('adminIssueSearch');
    const monthSelect = document.getElementById('adminMonthFilter');
    const yearSelect = document.getElementById('adminYearFilter');
    const statusSelect = document.getElementById('adminStatusFilter');

    const searchWords = (searchInput ? searchInput.value : '').trim().toLowerCase().split(/\s+/).filter(Boolean);
    const month = monthSelect ? monthSelect.value : '';
    const year = yearSelect ? yearSelect.value : '';
    const status = statusSelect ? statusSelect.value : '';

    let visible = 0;
    document.querySelectorAll('.admin-issue-row').forEach(row => {
        const matchMonth = !month || row.dataset.month === month;
        const matchYear = !year || row.dataset.year === year;
        const matchStatus = !status || row.dataset.status === status;
        const rowText = (row.dataset.search || row.textContent).toLowerCase();
        const matchSearch = searchWords.length === 0 || searchWords.some(w => rowText.includes(w));

        if (matchMonth && matchYear && matchStatus && matchSearch) {
            row.style.display = '';
            visible++;
        } else {
            row.style.display = 'none';
        }
    });

    const noMsg = document.getElementById('noAdminFilteredMsg');
    if (noMsg) noMsg.style.display = (visible === 0) ? 'block' : 'none';
}

function resetAdminFilters() {
    document.getElementById('adminIssueSearch').value = '';
    document.getElementById('adminMonthFilter').value = '';
    document.getElementById('adminYearFilter').value = '';
    document.getElementById('adminStatusFilter').value = '';
    filterAdminIssues();
}


// MULTI-IMAGE ATTACHMENT (1-3 PHOTOS)

const fileQueues = new WeakMap();

function handleMultiImageSelect(input, previewId, maxFiles = 3) {
    if (!fileQueues.has(input)) {
        fileQueues.set(input, new DataTransfer());
    }
    const dt = fileQueues.get(input);

    for (const file of input.files) {
        if (dt.files.length >= maxFiles) {
            alert(`You can only attach up to ${maxFiles} photos.`);
            break;
        }
        dt.items.add(file);
    }

    input.files = dt.files;
    renderMultiImagePreview(input, previewId, maxFiles);
}

function removeQueuedImage(input, index, previewId, maxFiles = 3) {
    const dt = fileQueues.get(input);
    const updatedDt = new DataTransfer();

    Array.from(dt.files).forEach((file, i) => {
        if (i !== index) updatedDt.items.add(file);
    });

    fileQueues.set(input, updatedDt);
    input.files = updatedDt.files;
    renderMultiImagePreview(input, previewId, maxFiles);
}

function renderMultiImagePreview(input, previewId, maxFiles) {
    const dt = fileQueues.get(input);
    const previewBox = document.getElementById(previewId);
    const btn = input.nextElementSibling;

    btn.textContent = `📷 + Choose Photos (${dt.files.length}/${maxFiles})`;
    btn.disabled = (dt.files.length >= maxFiles);
    previewBox.innerHTML = '';

    Array.from(dt.files).forEach((file, idx) => {
        const reader = new FileReader();
        reader.onload = function(e) {
            const wrapper = document.createElement('div');
            wrapper.style.cssText = 'position: relative; width: 50px; height: 50px;';

            const img = document.createElement('img');
            img.src = e.target.result;
            img.style.cssText = 'width: 100%; height: 100%; object-fit: cover; border-radius: 6px; border: 1px solid #ccc;';

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.textContent = '×';
            removeBtn.style.cssText = 'position: absolute; top: -6px; right: -6px; background: #d9534f; color: white; border: none; border-radius: 50%; width: 18px; height: 18px; font-size: 12px; line-height: 1; cursor: pointer;';
            removeBtn.onclick = () => removeQueuedImage(input, idx, previewId, maxFiles);

            wrapper.appendChild(img);
            wrapper.appendChild(removeBtn);
            previewBox.appendChild(wrapper);
        };
        reader.readAsDataURL(file);
    });
}

// ZOOM AND SLIDER FUNCTIONS FOR IMAGE 

let currentZoomList = new Array();
let currentZoomIndex = 0;

function openRowZoom(imgElement) {
    const row = imgElement.closest('tr');
    const imgs = Array.from(row.querySelectorAll('img[onclick*="openRowZoom"]'));
    currentZoomList = imgs.map(img => ({
        src: img.getAttribute('src'),
        label: img.alt || 'Photo'
    }));
    currentZoomIndex = imgs.indexOf(imgElement);
    updateZoomDisplay();
    document.getElementById('imageZoomModal').style.display = 'flex';
}

function changeZoomSlide(direction, event) {
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    if (currentZoomList.length <= 1) return;
    currentZoomIndex = (currentZoomIndex + direction + currentZoomList.length) % currentZoomList.length;
    updateZoomDisplay();
}

function updateZoomDisplay() {
    const item = currentZoomList[currentZoomIndex];
    if (!item) return;
    document.getElementById('zoomedImage').src = item.src;
    const hasMultiple = currentZoomList.length > 1;
    document.getElementById('zoomPrevBtn').style.display = hasMultiple ? 'block' : 'none';
    document.getElementById('zoomNextBtn').style.display = hasMultiple ? 'block' : 'none';
    const counter = document.getElementById('zoomCounter');
    counter.style.display = 'block';
    counter.textContent = hasMultiple
        ? `${item.label} (${currentZoomIndex + 1} / ${currentZoomList.length})`
        : item.label;
}

function closeZoom() {
    document.getElementById('imageZoomModal').style.display = 'none';
}

document.addEventListener('keydown', function(e) {
    if (document.getElementById('imageZoomModal').style.display === 'flex') {
        if (e.key === 'ArrowLeft') changeZoomSlide(-1);
        if (e.key === 'ArrowRight') changeZoomSlide(1);
        if (e.key === 'Escape') closeZoom();
    }
});
</script>

<?php require_once 'includes/footer.php'; ?>