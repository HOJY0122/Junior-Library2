<?php

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';
require_once 'includes/id_generator.php';

requireLogin();

$pageTitle = 'Facility Issue Report';
$userId = $_SESSION['user_id'] ?? null;

if (!$userId) {
    redirect('login.php');
}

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
    $facilityId = trim($_POST['facility_id'] ?? '');
    $description = trim($_POST['issue_description'] ?? '');

    try {
        if ($facilityId === '' || $description === '') {
            throw new Exception('Please complete all required fields.');
        }
        if (mb_strlen($description) > 100) {
            throw new Exception('Description cannot exceed 100 characters.');
        }

        $checkStmt = $pdo->prepare("SELECT facility_id FROM Facility WHERE facility_id = ?");
        $checkStmt->execute([$facilityId]);
        if (!$checkStmt->fetch()) {
            throw new Exception('Facility not found.');
        }

        [$issueImg1, $issueImg2, $issueImg3] = uploadMultipleImages($_FILES['issue_images'] ?? null, 'issues', 3);
        $issueId = generateIssueId($pdo);

        $insertStmt = $pdo->prepare("
            INSERT INTO Facility_Issue
            (
                issue_id,
                user_id,
                facility_id,
                issue_description,
                issue_image_file,
                issue_image_file_2,
                issue_image_file_3,
                report_date,
                issue_status
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE(), 'Pending')
        ");

        $insertStmt->execute([
            $issueId,
            $userId,
            $facilityId,
            $description,
            $issueImg1,
            $issueImg2,
            $issueImg3
        ]);

        setSuccess('Facility issue report submitted successfully.');
    } catch (PDOException $e) {
        setError('Unable to submit report. Please check the database and try again.');
    } catch (Exception $exception) {
        setError($exception->getMessage());
    }

    redirect('facility_report.php');
}

$facilityStmt = $pdo->query("SELECT facility_id, facility_name, location FROM Facility ORDER BY facility_id ASC");
$facilities = $facilityStmt->fetchAll(PDO::FETCH_ASSOC);

$reportStmt = $pdo->prepare("
    SELECT
        i.issue_id,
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
        r.reply_date,
        f.facility_name
    FROM Facility_Issue i
    INNER JOIN Facility f ON i.facility_id = f.facility_id
    LEFT JOIN Reply_Facility_Issue r ON i.issue_id = r.issue_id
    WHERE i.user_id = ?
    ORDER BY i.issue_id ASC
");
$reportStmt->execute([$userId]);
$reports = $reportStmt->fetchAll(PDO::FETCH_ASSOC);

require_once 'includes/header.php';
?>

<div class="main-content">
    <h1 class="page-title">Facility Issue Report</h1>
    <p class="page-description">Submit facility problems and view Admin replies.</p>

    <?php showMessage(); ?>

    <!-- Submit Issue Form -->
    <div class="dashboard-card">
        <h3>Submit New Issue</h3>

        <?php if (!empty($facilities)): ?>
            <form method="POST" action="facility_report.php" enctype="multipart/form-data">
                <?= csrfField() ?>

                <div class="form-group">
                    <label for="facility_id">Select Facility</label>
                    <select id="facility_id" name="facility_id" required>
                        <option value="">Choose Facility</option>
                        <?php foreach ($facilities as $facility): ?>
                            <option value="<?= e($facility['facility_id']) ?>">
                                <?= e($facility['facility_name']) ?> - <?= e($facility['location']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="issue_description">Issue Description</label>
                    <textarea id="issue_description" name="issue_description" maxlength="100" rows="4" placeholder="Describe the facility problem..." required></textarea>
                    <small>Maximum 100 characters.</small>
                </div>

                <div class="form-group">
                    <label>Attach Photos (Max 3, Optional)</label>
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <input type="file" name="issue_images[]" accept="image/*" multiple style="display: none;" onchange="handleMultiImageSelect(this, 'user-issue-preview', 3)">
                        <button type="button" class="btn btn-secondary" onclick="this.previousElementSibling.click()" style="background: #f0f2f5; color: #1b2d45; border: 1px solid #ccc; padding: 8px 14px; border-radius: 6px; cursor: pointer;">
                            📷 + Choose Photos (0/3)
                        </button>
                    </div>
                    <div id="user-issue-preview" style="display: flex; gap: 8px; margin-top: 8px; flex-wrap: wrap;"></div>
                </div>

                <button type="submit" class="btn btn-primary">Submit Report</button>
            </form>
        <?php else: ?>
            <p>No facilities available.</p>
        <?php endif; ?>
    </div>

    <br>

    <!-- User's Issue Reports -->
    <div class="dashboard-card">
        <h3>My Issue Reports</h3>

        <?php if (!empty($reports)): ?>

            <!-- Search & Filter Bar (With Enter Key Trigger & Search Button) -->
            <div style="display: flex; gap: 10px; margin-bottom: 15px; flex-wrap: wrap; background: #f8f9fa; padding: 12px; border-radius: 8px;">
                <input type="text" id="reportSearchInput" placeholder="Search ID, facility, description, or reply..." oninput="filterUserReports()" onkeydown="if(event.key==='Enter'){ event.preventDefault(); filterUserReports(); }" style="flex: 2; min-width: 210px; padding: 8px 12px; border: 1px solid #ccc; border-radius: 6px;">

                <select id="reportMonthFilter" onchange="filterUserReports()" style="flex: 1; min-width: 130px; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
                    <option value="">All Months</option>
                    <?php for ($m = 1; $m <= 12; $m++): $mPad = str_pad((string)$m, 2, '0', STR_PAD_LEFT); ?>
                        <option value="<?= $mPad ?>"><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                    <?php endfor; ?>
                </select>

                <select id="reportYearFilter" onchange="filterUserReports()" style="flex: 1; min-width: 120px; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
                    <option value="">All Years</option>
                    <?php
                    $years = array_unique(array_map(fn($r) => substr($r['report_date'], 0, 4), $reports));
                    rsort($years);
                    foreach ($years as $yr): ?>
                        <option value="<?= e($yr) ?>"><?= e($yr) ?></option>
                    <?php endforeach; ?>
                </select>

                <select id="reportStatusFilter" onchange="filterUserReports()" style="flex: 1; min-width: 140px; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
                    <option value="">All Statuses</option>
                    <option value="Pending">Pending</option>
                    <option value="In Progress">In Progress</option>
                    <option value="Resolved">Resolved</option>
                </select>

                <button type="button" class="btn btn-primary" onclick="filterUserReports()" style="padding: 8px 15px;">Search</button>
                <button type="button" onclick="resetUserFilters()" style="background: #e0e0e0; color: #333; border: none; padding: 8px 14px; border-radius: 6px; cursor: pointer; font-weight: bold;">Clear</button>
            </div>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Issue ID</th>
                            <th>Facility</th>
                            <th>Description</th>
                            <th>Issue Photos</th>
                            <th>Report Date</th>
                            <th>Issue Status</th>
                            <th>Reply Status</th>
                            <th>Admin Reply</th>
                            <th>Reply Photos</th>
                            <th>Reply Date</th>
                        </tr>
                    </thead>
                                 <tbody>
                        <?php foreach ($reports as $report): ?>
                            <?php
                            $rYear = substr($report['report_date'], 0, 4);
                            $rMonth = substr($report['report_date'], 5, 2);
                            $rSearch = strtolower($report['issue_id'] . ' ' . $report['facility_name'] . ' ' . $report['issue_description'] . ' ' . ($report['admin_reply_message'] ?? ''));
                            ?>
                            <tr class="report-row"
                                data-month="<?= e($rMonth) ?>"
                                data-year="<?= e($rYear) ?>"
                                data-status="<?= e($report['issue_status']) ?>"
                                data-search="<?= e($rSearch) ?>">

                                <td><?= e($report['issue_id']) ?></td>
                                <td><?= e($report['facility_name']) ?></td>
                                <td><?= e($report['issue_description']) ?></td>

                                <td style="min-width: 120px;">
                                    <?php
                                    $issueImgs = array_filter([
                                        $report['issue_image_file'],
                                        $report['issue_image_file_2'],
                                        $report['issue_image_file_3']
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

                                <td><?= e(formatDate($report['report_date'])) ?></td>
                                <td><?= e($report['issue_status']) ?></td>

                                <td>
                                    <?php if (!empty($report['reply_id']) && (int)$report['admin_reply_status'] === 1): ?>
                                        Replied
                                    <?php else: ?>
                                        Pending
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php if (!empty($report['reply_id'])): ?>
                                        <?= nl2br(e($report['admin_reply_message'])) ?>
                                    <?php else: ?>
                                        Waiting for Admin reply
                                    <?php endif; ?>
                                </td>

                                <td style="min-width: 120px;">
                                    <?php
                                    $replyImgs = array_filter([
                                        $report['reply_image_file'],
                                        $report['reply_image_file_2'],
                                        $report['reply_image_file_3']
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
                                    <?= !empty($report['reply_date']) ? e(formatDate($report['reply_date'])) : '-' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p id="noFilteredReportsMsg" style="display: none; color: #666; margin-top: 10px;">No reports match your selected filters.</p>
            </div>
        <?php else: ?>
            <p>You have not submitted any facility issue reports.</p>
        <?php endif; ?>
    </div>
</div>

<!-- ISSUE & REPLY IMAGE ZOOM MODAL WITH ARROWS -->
<div id="imageZoomModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.9); z-index: 9999; align-items: center; justify-content: center; user-select: none;" onclick="closeZoom()">
    <span style="position: absolute; top: 20px; right: 30px; color: white; font-size: 40px; font-weight: bold; cursor: pointer; z-index: 10001;" onclick="closeZoom()">&times;</span>
    <button type="button" id="zoomPrevBtn" onclick="changeZoomSlide(-1, event)" style="position: absolute; left: 20px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.2); color: white; border: none; border-radius: 50%; width: 50px; height: 50px; font-size: 24px; cursor: pointer; z-index: 10001;">❮</button>
    <img id="zoomedImage" src="" alt="Zoomed Image" onclick="event.stopPropagation()" style="max-width: 85%; max-height: 85%; object-fit: contain; box-shadow: 0 0 20px rgba(0,0,0,0.5); border-radius: 8px; cursor: default;">
    <button type="button" id="zoomNextBtn" onclick="changeZoomSlide(1, event)" style="position: absolute; right: 20px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.2); color: white; border: none; border-radius: 50%; width: 50px; height: 50px; font-size: 24px; cursor: pointer; z-index: 10001;">❯</button>
    <div id="zoomCounter" style="position: absolute; bottom: 20px; color: white; background: rgba(0,0,0,0.6); padding: 6px 14px; border-radius: 15px; font-size: 14px;"></div>
</div>

<script>

// FACILITY REPORT FILTERS

function filterUserReports() {
    const searchInput = document.getElementById('reportSearchInput');
    const monthSelect = document.getElementById('reportMonthFilter');
    const yearSelect = document.getElementById('reportYearFilter');
    const statusSelect = document.getElementById('reportStatusFilter');

    const searchWords = (searchInput ? searchInput.value : '').trim().toLowerCase().split(/\s+/).filter(Boolean);
    const month = monthSelect ? monthSelect.value : '';
    const year = yearSelect ? yearSelect.value : '';
    const status = statusSelect ? statusSelect.value : '';

    let visible = 0;
    document.querySelectorAll('.report-row').forEach(row => {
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

    const noMsg = document.getElementById('noFilteredReportsMsg');
    if (noMsg) noMsg.style.display = (visible === 0) ? 'block' : 'none';
}

function resetUserFilters() {
    document.getElementById('reportSearchInput').value = '';
    document.getElementById('reportMonthFilter').value = '';
    document.getElementById('reportYearFilter').value = '';
    document.getElementById('reportStatusFilter').value = '';
    filterUserReports();
}


// 2. MULTI-IMAGE PICKER ATTACHMENT (1-3 PHOTOS)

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
            wrapper.style.cssText = 'position: relative; width: 55px; height: 55px;';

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


// ZOOM AND SLIDER FUNCTION FOR IMAGE 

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
