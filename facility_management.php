<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

if ($_SESSION['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

$pageTitle = 'Facility Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

      
// ADD FACILITY
        
        if ($action === 'add') {

            $facilityId = generateFacilityId($pdo);
            $facilityName = trim($_POST['facility_name'] ?? '');
            $location = trim($_POST['location'] ?? '');
            $capacity = filter_var($_POST['capacity'] ?? '', FILTER_VALIDATE_INT);
            $facilityType = trim($_POST['facility_type'] ?? '');
            $description = trim($_POST['facility_description'] ?? '');

            if (
                $facilityName === '' ||
                $location === '' ||
                $capacity === false ||
                $capacity < 1 ||
                $facilityType === ''
            ) {
                throw new Exception('Please enter all facility details correctly.');
            }

          
            $maxCapacity = 50; 
            if ($facilityType === 'Private Study Room') {
                $maxCapacity = 2;
            } elseif ($facilityType === 'Discussion Room') {
                $maxCapacity = 10;
            } elseif ($facilityType === 'IT Computer Lab') {
                $maxCapacity = 50;
            } else {
                throw new Exception('Invalid facility type selected.');
            }

            if ($capacity > $maxCapacity) {
                throw new Exception("Capacity for {$facilityType} cannot exceed {$maxCapacity} people.");
            }

            if (strlen($description) > 100) {
                throw new Exception('Facility description cannot exceed 100 characters.');
            }

            // Upload up to 3 images
            $img1 = uploadImage($_FILES['facility_image_1'] ?? null, 'facilities');
            $img2 = uploadImage($_FILES['facility_image_2'] ?? null, 'facilities');
            $img3 = uploadImage($_FILES['facility_image_3'] ?? null, 'facilities');

            $stmt = $pdo->prepare("
                INSERT INTO Facility
                (facility_id, facility_name, location, capacity, facility_type, facility_description, facility_image_file, facility_image_file_2, facility_image_file_3, facility_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Available')
            ");

            $stmt->execute([
                $facilityId, $facilityName, $location, $capacity, $facilityType, $description, $img1, $img2, $img3
            ]);

            setSuccess('Facility added successfully.');
        }

        
// UPDATE FACILITY
        
        elseif ($action === 'update') {

            $facilityId = trim($_POST['facility_id'] ?? '');
            $facilityName = trim($_POST['facility_name'] ?? '');
            $location = trim($_POST['location'] ?? '');
            $capacity = filter_var($_POST['capacity'] ?? '', FILTER_VALIDATE_INT);
            $facilityType = trim($_POST['facility_type'] ?? '');
            $description = trim($_POST['facility_description'] ?? '');
            $facilityStatus = $_POST['facility_status'] ?? '';

            if (
                $facilityId === '' ||
                $facilityName === '' ||
                $location === '' ||
                $capacity === false ||
                $capacity < 1 ||
                $facilityType === ''
            ) {
                throw new Exception('Please enter all facility details correctly.');
            }

            // CAPACITY VALIDATION FOR UPDATE
            $maxCapacity = 50; 
            if ($facilityType === 'Private Study Room') {
                $maxCapacity = 2;
            } elseif ($facilityType === 'Discussion Room') {
                $maxCapacity = 10;
            } elseif ($facilityType === 'IT Computer Lab') {
                $maxCapacity = 50;
            } else {
                throw new Exception('Invalid facility type selected.');
            }

            if ($capacity > $maxCapacity) {
                throw new Exception("Capacity for {$facilityType} cannot exceed {$maxCapacity} people.");
            }

            if (strlen($description) > 100) {
                throw new Exception('Facility description cannot exceed 100 characters.');
            }

            $allowedStatuses = ['Available', 'Closed', 'Under Maintenance'];
            if (!in_array($facilityStatus, $allowedStatuses, true)) {
                throw new Exception('Invalid facility status.');
            }

            $stmt = $pdo->prepare("SELECT facility_image_file, facility_image_file_2, facility_image_file_3 FROM Facility WHERE facility_id = ?");
            $stmt->execute([$facilityId]);
            $existing = $stmt->fetch();

            if (!$existing) {
                throw new Exception('Facility not found.');
            }

            if ($facilityStatus !== 'Available') {
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) FROM Booking 
                    WHERE facility_id = ? AND booking_status IN ('Pending', 'Booked') 
                    AND (booking_date > CURDATE() OR (booking_date = CURDATE() AND end_time > CURTIME()))
                ");
                $stmt->execute([$facilityId]);
                if ((int)$stmt->fetchColumn() > 0) {
                    throw new Exception('Cannot close this facility because it has upcoming active bookings.');
                }
            }

            // Handle image replacements
            $newImg1 = uploadImage($_FILES['facility_image_1'] ?? null, 'facilities');
            $newImg2 = uploadImage($_FILES['facility_image_2'] ?? null, 'facilities');
            $newImg3 = uploadImage($_FILES['facility_image_3'] ?? null, 'facilities');

            $finalImg1 = $newImg1 ?? $existing['facility_image_file'];
            $finalImg2 = $newImg2 ?? $existing['facility_image_file_2'];
            $finalImg3 = $newImg3 ?? $existing['facility_image_file_3'];

            // Delete old images only if replaced
            if ($newImg1 && $existing['facility_image_file']) deleteUploadedImage($existing['facility_image_file']);
            if ($newImg2 && $existing['facility_image_file_2']) deleteUploadedImage($existing['facility_image_file_2']);
            if ($newImg3 && $existing['facility_image_file_3']) deleteUploadedImage($existing['facility_image_file_3']);

            $stmt = $pdo->prepare("
                UPDATE Facility
                SET facility_name = ?, location = ?, capacity = ?, facility_type = ?, facility_description = ?, 
                    facility_image_file = ?, facility_image_file_2 = ?, facility_image_file_3 = ?, facility_status = ?
                WHERE facility_id = ?
            ");

            $stmt->execute([
                $facilityName, $location, $capacity, $facilityType, $description, $finalImg1, $finalImg2, $finalImg3, $facilityStatus, $facilityId
            ]);

            setSuccess('Facility updated successfully.');
        }

// DELETE FACILITY
        
        elseif ($action === 'delete') {

            $facilityId = trim($_POST['facility_id'] ?? '');
            if ($facilityId === '') throw new Exception('Invalid facility ID.');

            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM Booking 
                WHERE facility_id = ? AND booking_status IN ('Pending', 'Booked') 
                AND (booking_date > CURDATE() OR (booking_date = CURDATE() AND end_time > CURTIME()))
            ");
            $stmt->execute([$facilityId]);
            if ((int)$stmt->fetchColumn() > 0) throw new Exception('Cannot delete a facility with active or upcoming bookings.');

            // Delete images from folder before deleted
            $stmt = $pdo->prepare("SELECT facility_image_file, facility_image_file_2, facility_image_file_3 FROM Facility WHERE facility_id = ?");
            $stmt->execute([$facilityId]);
            $imgs = $stmt->fetch();
            if ($imgs) {
                deleteUploadedImage($imgs['facility_image_file']);
                deleteUploadedImage($imgs['facility_image_file_2']);
                deleteUploadedImage($imgs['facility_image_file_3']);
            }

            $stmt = $pdo->prepare("DELETE FROM Facility WHERE facility_id = ?");
            $stmt->execute([$facilityId]);
            if ($stmt->rowCount() === 0) throw new Exception('Facility not found.');

            setSuccess('Facility deleted successfully.');
        } else {
            throw new Exception('Invalid action.');
        }

    } catch (PDOException $e) {
        if ($e->getCode() === '23000') setError('Unable to save. The ID may exist or related records prevent this.');
        else setError('Database error. Please check your facility table.');
    } catch (Exception $e) {
        setError($e->getMessage());
    }

    redirect('facility_management.php');
}

$stmt = $pdo->query("SELECT * FROM Facility ORDER BY facility_id ASC");
$facilities = $stmt->fetchAll();

require_once 'includes/header.php';
?>

<div class="page-header">
    <h1>Facility Management</h1>
    <p>Add, view, update and manage library facilities.</p>
</div>

<?php showMessage(); ?>

<section class="content-section">
    <h2>Add New Facility</h2>
    <form method="POST" action="facility_management.php" enctype="multipart/form-data">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="add">

        <div class="form-group">
            <label for="facility_name">Facility Name</label>
            <input type="text" id="facility_name" name="facility_name" maxlength="30" required>
        </div>

        <div class="form-group">
            <label for="location">Location</label>
            <input type="text" id="location" name="location" maxlength="50" required>
        </div>

        <div class="form-group">
            <label for="facility_type">Facility Type</label>
            <select id="facility_type" name="facility_type" required>
                <option value="">-- Select Facility Type --</option>
                <option value="Private Study Room">Private Study Room</option>
                <option value="Discussion Room">Discussion Room</option>
                <option value="IT Computer Lab">IT Computer Lab</option>
            </select>
        </div>

        <div class="form-group">
            <label for="capacity">Capacity</label>
            <input type="number" id="capacity" name="capacity" min="1" required>
            <small id="capacity-hint" style="color: #d9534f; font-weight: bold;"></small>
        </div>

        <div class="form-group">
            <label for="facility_description">Facility Description</label>
            <input type="text" id="facility_description" name="facility_description" maxlength="100">
        </div>

        <div class="form-group">
            <label for="facility_image_1">Facility Image 1 (Main)</label>
            <input type="file" id="facility_image_1" name="facility_image_1" accept="image/*">
        </div>
        <div class="form-group">
            <label for="facility_image_2">Facility Image 2 (Optional)</label>
            <input type="file" id="facility_image_2" name="facility_image_2" accept="image/*">
        </div>
        <div class="form-group">
            <label for="facility_image_3">Facility Image 3 (Optional)</label>
            <input type="file" id="facility_image_3" name="facility_image_3" accept="image/*">
        </div>

        <button type="submit" class="btn btn-primary">Add Facility</button>
    </form>
</section>

<section class="content-section">
    <h2>Facility List</h2>
    <?php if (count($facilities) > 0): ?>
        <!-- Facility List Search & Filter Bar -->
<div style="display: flex; gap: 10px; margin-bottom: 15px; flex-wrap: wrap; background: #f8f9fa; padding: 12px; border-radius: 8px;">
    <input type="text" id="facilitySearchInput" placeholder="Search ID, name, location, or description..." oninput="filterFacilities()" onkeydown="if(event.key==='Enter'){ event.preventDefault(); filterFacilities(); }" style="flex: 2; min-width: 210px; padding: 8px 12px; border: 1px solid #ccc; border-radius: 6px;">

    <select id="facilityCategoryFilter" onchange="filterFacilities()" style="flex: 1; min-width: 160px; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
        <option value="">All Categories</option>
        <option value="Private Study Room">Private Study Room</option>
        <option value="Discussion Room">Discussion Room</option>
        <option value="IT Computer Lab">IT Computer Lab</option>
    </select>

    <select id="facilityStatusFilter" onchange="filterFacilities()" style="flex: 1; min-width: 150px; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
        <option value="">All Statuses</option>
        <option value="Available">Available</option>
        <option value="Closed">Closed</option>
        <option value="Under Maintenance">Under Maintenance</option>
    </select>

    <input type="number" id="facilityCapacityFilter" min="1" placeholder="Min Capacity..." oninput="filterFacilities()" onkeydown="if(event.key==='Enter'){ event.preventDefault(); filterFacilities(); }" style="flex: 1; min-width: 130px; padding: 8px 12px; border: 1px solid #ccc; border-radius: 6px;">

    <button type="button" class="btn btn-primary" onclick="filterFacilities()" style="padding: 8px 15px;">Search</button>
    <button type="button" onclick="resetFacilityFilters()" style="background: #e0e0e0; color: #333; border: none; padding: 8px 14px; border-radius: 6px; cursor: pointer; font-weight: bold;">Clear</button>
</div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Facility ID</th>
                        <th>Images</th>
                        <th>Facility Name</th>
                        <th>Location</th>
                        <th>Capacity</th>
                        <th>Type</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>Update</th>
                        <th>Delete</th>
                    </tr>
                </thead>
                <tbody>
                     <?php foreach ($facilities as $facility): ?>
                        <?php
                        $fSearch = strtolower(
                            $facility['facility_id'] . ' ' .
                            $facility['facility_name'] . ' ' .
                            $facility['location'] . ' ' .
                            $facility['facility_type'] . ' ' .
                            ($facility['facility_description'] ?? '')
                        );
                        ?>
                        <tr class="facility-row"
                            data-category="<?= e($facility['facility_type']) ?>"
                            data-status="<?= e($facility['facility_status']) ?>"
                            data-capacity="<?= (int)$facility['capacity'] ?>"
                            data-search="<?= e($fSearch) ?>">

                            <td><?= e($facility['facility_id']) ?></td>
                            
                            <!-- Display up to 3 images -->
                            <td style="min-width: 120px;">
                                <?php 
                                $imgs = [
                                    $facility['facility_image_file'], 
                                    $facility['facility_image_file_2'], 
                                    $facility['facility_image_file_3']
                                ];
                                $hasImages = false;
                                foreach ($imgs as $img) {
                                    if (!empty($img)) {
                                        echo '<img src="' . e($img) . '" alt="" style="max-width:50px;border-radius:4px;margin-right:2px;">';
                                        $hasImages = true;
                                    }
                                }
                                if (!$hasImages) echo '-';
                                ?>
                            </td>

                            <td><?= e($facility['facility_name']) ?></td>
                            <td><?= e($facility['location']) ?></td>
                            <td><?= e($facility['capacity']) ?></td>
                            <td><?= e($facility['facility_type']) ?></td>
                            <td><?= e($facility['facility_description'] ?? '') ?></td>
                            <td><?= e($facility['facility_status']) ?></td>
                            
                            <td style="min-width: 300px;">
                                <form method="POST" action="facility_management.php" enctype="multipart/form-data">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="facility_id" value="<?= e($facility['facility_id']) ?>">
                                    
                                    <div style="display: flex; flex-direction: column; gap: 5px;">
                                        <input type="text" name="facility_name" maxlength="30" value="<?= e($facility['facility_name']) ?>" placeholder="Facility Name" required>
                                        <input type="text" name="location" maxlength="50" value="<?= e($facility['location']) ?>" placeholder="Location" required>
                                        
                                        <select name="facility_type" required onchange="updateUpdateFormCapacity(this)">
                                            <option value="Private Study Room" <?= $facility['facility_type'] === 'Private Study Room' ? 'selected' : '' ?>>Private Study Room (Max 2)</option>
                                            <option value="Discussion Room" <?= $facility['facility_type'] === 'Discussion Room' ? 'selected' : '' ?>>Discussion Room (Max 10)</option>
                                            <option value="IT Computer Lab" <?= $facility['facility_type'] === 'IT Computer Lab' ? 'selected' : '' ?>>IT Computer Lab (Max 50)</option>
                                        </select>

                                        <input type="number" name="capacity" min="1" value="<?= e($facility['capacity']) ?>" placeholder="Capacity" required>
                                        
                                        <input type="text" name="facility_description" maxlength="100" value="<?= e($facility['facility_description'] ?? '') ?>" placeholder="Description">
                                        
                                        <select name="facility_status" required>
                                            <option value="Available" <?= $facility['facility_status'] === 'Available' ? 'selected' : '' ?>>Available</option>
                                            <option value="Closed" <?= $facility['facility_status'] === 'Closed' ? 'selected' : '' ?>>Closed</option>
                                            <option value="Under Maintenance" <?= $facility['facility_status'] === 'Under Maintenance' ? 'selected' : '' ?>>Under Maintenance</option>
                                        </select>

                                        <small>Replace Image 1:</small>
                                        <input type="file" name="facility_image_1" accept="image/*">
                                        <small>Replace Image 2:</small>
                                        <input type="file" name="facility_image_2" accept="image/*">
                                        <small>Replace Image 3:</small>
                                        <input type="file" name="facility_image_3" accept="image/*">

                                        <button type="submit" class="btn btn-primary">Update</button>
                                    </div>
                                </form>
                            </td>
                            
                            <td>
                                <form method="POST" action="facility_management.php" data-confirm="Are you sure you want to delete this facility?" data-confirm-title="Delete Facility" data-confirm-ok="Delete" data-confirm-danger>
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="facility_id" value="<?= e($facility['facility_id']) ?>">
                                    <button type="submit" class="btn btn-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p>No facilities available.</p>
    <?php endif; ?>

    
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    
// Create facility

    const typeSelect = document.getElementById('facility_type');
    const capacityInput = document.getElementById('capacity');
    const hintText = document.getElementById('capacity-hint');

    function updateAddFormLimits() {
        let maxCap = 0;
        let type = typeSelect.value;

        if (type === 'Private Study Room') maxCap = 2;
        else if (type === 'Discussion Room') maxCap = 10;
        else if (type === 'IT Computer Lab') maxCap = 50;

        if (maxCap > 0) {
            capacityInput.max = maxCap;
            hintText.textContent = "Maximum allowed: " + maxCap;
            if (parseInt(capacityInput.value) > maxCap) capacityInput.value = maxCap;
        } else {
            capacityInput.removeAttribute('max');
            hintText.textContent = "";
            capacityInput.value = "";
        }
    }

    if (typeSelect && capacityInput) {
        typeSelect.addEventListener('change', updateAddFormLimits);
        capacityInput.addEventListener('input', function() {
            let max = parseInt(this.max);
            if (this.value > max && max > 0) this.value = max;
        });
    }

    
    // Update facility
   
   
    const updateTypeSelects = document.querySelectorAll('select[name="facility_type"]');

    updateTypeSelects.forEach(function(select) {
        if (select.id === 'facility_type') return;

        select.addEventListener('change', function() {
            let form = this.closest('form');
            let updateCapacityInput = form.querySelector('input[name="capacity"]');
            
            let maxCap = 0;
            let type = this.value;

            if (type === 'Private Study Room') maxCap = 2;
            else if (type === 'Discussion Room') maxCap = 10;
            else if (type === 'IT Computer Lab') maxCap = 50;

            if (maxCap > 0) {
                // Facility maximum capacity 
                updateCapacityInput.max = maxCap;
                
                if (parseInt(updateCapacityInput.value) > maxCap) {
                    updateCapacityInput.value = maxCap;
                }
            }
        });

        select.dispatchEvent(new Event('change'));
        let form = select.closest('form');
        let updateCapacityInput = form.querySelector('input[name="capacity"]');
        updateCapacityInput.addEventListener('input', function() {
            let max = parseInt(this.max);
            if (this.value > max && max > 0) this.value = max;
        });
    });

});

function filterFacilities() {
    const searchInput = document.getElementById('facilitySearchInput');
    const categorySelect = document.getElementById('facilityCategoryFilter');
    const statusSelect = document.getElementById('facilityStatusFilter');
    const capacityInput = document.getElementById('facilityCapacityFilter');

    const searchWords = (searchInput ? searchInput.value : '').trim().toLowerCase().split(/\s+/).filter(Boolean);
    const category = categorySelect ? categorySelect.value : '';
    const status = statusSelect ? statusSelect.value : '';
    const minCap = capacityInput && capacityInput.value !== '' ? parseInt(capacityInput.value, 10) : 0;

    let visible = 0;
    document.querySelectorAll('.facility-row').forEach(row => {
        const matchCategory = !category || row.dataset.category === category;
        const matchStatus = !status || row.dataset.status === status;
        const rowCap = parseInt(row.dataset.capacity || '0', 10);
        const matchCapacity = minCap <= 0 || rowCap >= minCap;
        const rowText = (row.dataset.search || row.textContent).toLowerCase();
        const matchSearch = searchWords.length === 0 || searchWords.some(w => rowText.includes(w));

        if (matchCategory && matchStatus && matchCapacity && matchSearch) {
            row.style.display = '';
            visible++;
        } else {
            row.style.display = 'none';
        }
    });

    const noMsg = document.getElementById('noFilteredFacilitiesMsg');
    if (noMsg) noMsg.style.display = (visible === 0) ? 'block' : 'none';
}

function resetFacilityFilters() {
    document.getElementById('facilitySearchInput').value = '';
    document.getElementById('facilityCategoryFilter').value = '';
    document.getElementById('facilityStatusFilter').value = '';
    document.getElementById('facilityCapacityFilter').value = '';
    filterFacilities();
}

</script>

<?php require_once 'includes/footer.php'; ?>