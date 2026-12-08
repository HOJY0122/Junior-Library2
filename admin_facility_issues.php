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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        
        // DELETE ISSUE REPORT AND ALL PHOTOS
        
        if ($action === 'delete') {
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
                        <th class="sticky-action">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($issues as $issue): ?>
                        <?php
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
                            <td style="min-width: 90px;">
                                <?php
                                $issueImgs = array_filter([
                                    $issue['issue_image_file'],
                                    $issue['issue_image_file_2'],
                                    $issue['issue_image_file_3']
                                ]);
                                if (!empty($issueImgs)) {
                                    $idx = 1;
                                    foreach ($issueImgs as $img) {
                                        echo '<img src="' . e($img) . '" alt="Issue Photo ' . $idx . '" onclick="openRowZoom(this)" style="width:38px;height:38px;object-fit:cover;border-radius:6px;margin:0 3px 3px 0;cursor:zoom-in;">';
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
                                    <br><small>Replied <?= e(formatDate($issue['reply_date'])) ?></small>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>

                            <!-- Reply Photos (1-3 Zoomable) -->
                            <td style="min-width: 90px;">
                                <?php
                                $replyImgs = array_filter([
                                    $issue['reply_image_file'],
                                    $issue['reply_image_file_2'],
                                    $issue['reply_image_file_3']
                                ]);
                                if (!empty($replyImgs)) {
                                    $idx = 1;
                                    foreach ($replyImgs as $img) {
                                        echo '<img src="' . e($img) . '" alt="Reply Photo ' . $idx . '" onclick="openRowZoom(this)" style="width:38px;height:38px;object-fit:cover;border-radius:6px;margin:0 3px 3px 0;cursor:zoom-in;">';
                                        $idx++;
                                    }
                                } else {
                                    echo '-';
                                }
                                ?>
                            </td>

                            <!-- Reply opens its own page; Delete stays here -->
                            <td class="sticky-action">
                                <div class="action-stack">
                                    <a href="admin_issue_reply.php?id=<?= e(urlencode($issue['issue_id'])) ?>"
                                       class="btn <?= empty($issue['reply_id']) ? 'btn-primary' : 'btn-outline' ?>">
                                        <?= empty($issue['reply_id']) ? 'Reply' : 'Edit Reply' ?>
                                    </a>
                                    <form method="POST" action="admin_facility_issues.php" data-confirm="Are you sure you want to delete this issue report?" data-confirm-title="Delete Issue Report" data-confirm-ok="Delete" data-confirm-danger>
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="issue_id" value="<?= e($issue['issue_id']) ?>">
                                    <button type="submit" class="btn btn-danger">Delete</button>
                                </form>
                                </div>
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