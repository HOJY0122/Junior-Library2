<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

requireLogin();

// GET BOOKED SLOTS & FACILITY STATUS

if (isset($_GET['get_schedule'])) {
    header('Content-Type: application/json');
    
    $facilityId = $_GET['facility_id'] ?? '';
    $date = $_GET['date'] ?? '';
    
    if ($facilityId === '' || $date === '') {
        echo json_encode(['error' => 'Missing parameters']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT facility_status FROM Facility WHERE facility_id = ?");
    $stmt->execute([$facilityId]);
    $facilityStatus = $stmt->fetchColumn();
    
    $stmt = $pdo->prepare("
        SELECT start_time, end_time 
        FROM Booking 
        WHERE facility_id = ? 
        AND booking_date = ? 
        AND booking_status = 'Booked'
    ");
    $stmt->execute([$facilityId, $date]);
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'status' => $facilityStatus,
        'bookings' => $bookings
    ]);
    exit;
}

$pageTitle = 'Facility Booking';
$userId = $_SESSION['user_id'];

// Process booking or cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'book') {
            $facilityId = trim($_POST['facility_id'] ?? '');
            $bookingDate = $_POST['booking_date'] ?? '';
            $startTime = $_POST['start_time'] ?? '';
            $endTime = $_POST['end_time'] ?? '';

            if ($facilityId === '' || $bookingDate === '' || $startTime === '' || $endTime === '') {
                throw new Exception('Please select a facility, date, and at least one time slot.');
            }

            $date = DateTime::createFromFormat('!Y-m-d', $bookingDate);
            if (!$date || $date->format('Y-m-d') !== $bookingDate) throw new Exception('Invalid booking date.');
            if ($bookingDate < date('Y-m-d')) throw new Exception('You cannot book a date in the past.');

            if ($startTime < '07:00' || $endTime > '19:00') {
                throw new Exception('Bookings are only allowed between 7:00 AM and 7:00 PM.');
            }

            if ($bookingDate === date('Y-m-d') && $startTime <= date('H:i')) {
                throw new Exception('The booking start time must be in the future.');
            }

            $startTimestamp = strtotime($startTime);
            $endTimestamp = strtotime($endTime);
            $newHours = ($endTimestamp - $startTimestamp) / 3600;

            if ($newHours <= 0 || $newHours > 3) {
                throw new Exception('You can only book between 1 and 3 hours per day.');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT facility_id, facility_name, facility_status FROM Facility WHERE facility_id = ? FOR UPDATE");
            $stmt->execute([$facilityId]);
            $facility = $stmt->fetch();

            if (!$facility) throw new Exception('Facility not found.');
            if ($facility['facility_status'] !== 'Available') {
                throw new Exception('This facility is currently ' . $facility['facility_status'] . ' and cannot be booked.');
            }

            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM Booking
                WHERE facility_id = ? AND booking_date = ? AND booking_status = 'Booked'
                AND start_time < ? AND end_time > ?
            ");
            $stmt->execute([$facilityId, $bookingDate, $endTime, $startTime]);

            if ((int)$stmt->fetchColumn() > 0) {
                throw new Exception('One or more selected time slots are already booked.');
            }

            $bookingId = generateBookingId($pdo);
            $stmt = $pdo->prepare("
                INSERT INTO Booking (booking_id, user_id, facility_id, booking_date, start_time, end_time, booking_status)
                VALUES (?, ?, ?, ?, ?, ?, 'Booked')
            ");
            $stmt->execute([$bookingId, $userId, $facilityId, $bookingDate, $startTime, $endTime]);

            $pdo->commit();
            setSuccess('Facility booked successfully.');

        } elseif ($action === 'cancel') {
            $bookingId = trim($_POST['booking_id'] ?? '');
            if ($bookingId === '') throw new Exception('Invalid booking ID.');

            $stmt = $pdo->prepare("SELECT booking_id, booking_date, start_time, booking_status FROM Booking WHERE booking_id = ? AND user_id = ?");
            $stmt->execute([$bookingId, $userId]);
            $booking = $stmt->fetch();

            if (!$booking) throw new Exception('Booking record not found.');
            if ($booking['booking_status'] === 'Cancelled') throw new Exception('This booking has already been cancelled.');

            $bookingStart = strtotime($booking['booking_date'] . ' ' . $booking['start_time']);
            if ($bookingStart <= time()) throw new Exception('You can only cancel a booking before its start time.');

            $stmt = $pdo->prepare("UPDATE Booking SET booking_status = 'Cancelled' WHERE booking_id = ? AND user_id = ?");
            $stmt->execute([$bookingId, $userId]);

            setSuccess('Booking cancelled successfully.');
        } else {
            throw new Exception('Invalid action.');
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        setError('Database error. Unable to complete your booking.');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        setError($e->getMessage());
    }

    $redirectUrl = 'facility_booking.php';
    if (!empty($_GET['type'])) {
        $redirectUrl .= '?type=' . urlencode($_GET['type']);
    }
    redirect($redirectUrl);
}

// GET AVAILABLE FACILITIES

$initialType = isset($_GET['type']) ? trim($_GET['type']) : '';
$initialSearch = isset($_GET['search']) ? trim($_GET['search']) : '';
$initialCapacity = isset($_GET['capacity']) ? min(20, max(0, (int)$_GET['capacity'])) : 0;

$stmt = $pdo->query("
    SELECT facility_id, facility_name, location, capacity, facility_type, 
           facility_image_file, facility_image_file_2, facility_image_file_3, facility_description, facility_status
    FROM Facility
    WHERE facility_status = 'Available'
    ORDER BY facility_name ASC
");
$facilities = $stmt->fetchAll();

// BOOKING HISTORY SEARCH 

$historyDate = isset($_GET['history_date']) ? trim($_GET['history_date']) : '';
$historyFacility = isset($_GET['history_facility']) ? trim($_GET['history_facility']) : '';
$historyStatus = isset($_GET['history_status']) ? trim($_GET['history_status']) : '';

$historyQuery = "
    SELECT b.booking_id, b.facility_id, b.booking_date, b.start_time, b.end_time, b.booking_status, f.facility_name, f.location
    FROM Booking b INNER JOIN Facility f ON b.facility_id = f.facility_id
    WHERE b.user_id = ?
";
$historyParams = [$userId];

if ($historyDate !== '') { $historyQuery .= " AND b.booking_date = ?"; $historyParams[] = $historyDate; }
if ($historyFacility !== '') { $historyQuery .= " AND b.facility_id = ?"; $historyParams[] = $historyFacility; }
if ($historyStatus !== '') {
    if ($historyStatus === 'Completed') {
        $historyQuery .= " AND b.booking_status = 'Booked' AND TIMESTAMP(b.booking_date, b.end_time) <= NOW()";
    } else {
        $historyQuery .= " AND b.booking_status = ?";
        $historyParams[] = $historyStatus;
    }
}
$historyQuery .= " ORDER BY b.booking_date DESC, b.start_time ASC";

$stmt = $pdo->prepare($historyQuery);
$stmt->execute($historyParams);
$bookings = $stmt->fetchAll();

$stmt = $pdo->query("SELECT facility_id, facility_name FROM Facility ORDER BY facility_name ASC");
$allFacilities = $stmt->fetchAll();

require_once 'includes/header.php';
?>

<style>
    /* Category & Card CSS */
    .category-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px; }
    .category-card { background: #fff; border: 2px solid #e0e0e0; border-radius: 12px; padding: 30px 20px; text-align: center; transition: all 0.3s ease; cursor: pointer; text-decoration: none; display: block; }
    .category-card:hover { border-color: #1b2d45; box-shadow: 0 8px 20px rgba(0,0,0,0.1); transform: translateY(-5px); }
    .category-icon { font-size: 40px; margin-bottom: 15px; display: block; }
    .category-title { font-size: 20px; font-weight: bold; color: #1b2d45; margin-bottom: 10px; }
    .category-desc { font-size: 14px; color: #666; margin-bottom: 15px; }

    .facility-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; }
    .facility-card { background: #fff; border: 1px solid #e0e0e0; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); display: flex; flex-direction: column; }
    
    /* Quick Category Toggle Pills */
    .quick-pill { background: #f0f2f5; color: #1b2d45; padding: 6px 14px; border-radius: 20px; font-size: 14px; font-weight: bold; border: 1px solid #d0d7de; cursor: pointer; transition: all 0.2s; user-select: none; }
    .quick-pill:hover { background: #e2e6ea; }
    .quick-pill.active { background: #1b2d45; color: #ffffff; border-color: #1b2d45; }

    /* PERFECT FIT SLIDER CSS */
    .slider-container { position: relative; width: 100%; height: 220px; background-color: #f4f4f4; overflow: hidden; border-radius: 12px 12px 0 0; }
    .slider-track { display: flex; height: 100%; transition: transform 0.3s ease-in-out; }
    .slider-track img { width: 100%; height: 100%; object-fit: cover; flex-shrink: 0; display: block; }
    
    .slider-btn { position: absolute; top: 50%; transform: translateY(-50%); background: rgba(255, 255, 255, 0.8); color: #333; border: none; border-radius: 50%; width: 32px; height: 32px; cursor: pointer; font-size: 14px; display: flex; align-items: center; justify-content: center; z-index: 10; box-shadow: 0 2px 5px rgba(0,0,0,0.2); transition: background 0.2s; }
    .slider-btn:hover { background: #fff; }
    .slider-btn.prev { left: 10px; }
    .slider-btn.next { right: 10px; }
    .slider-badge { position: absolute; bottom: 10px; right: 10px; background: rgba(0,0,0,0.6); color: white; padding: 4px 10px; border-radius: 12px; font-size: 12px; z-index: 10; }

    .facility-info { padding: 15px; display: flex; flex-direction: column; flex-grow: 1; }
    .facility-title { font-size: 18px; font-weight: bold; margin: 0 0 5px 0; color: #1b2d45; }
    .facility-meta { font-size: 14px; color: #666; margin-bottom: 10px; display: flex; gap: 10px; }
    .btn-book { display: block; width: 100%; text-align: center; background-color: #1b2d45; color: white; padding: 10px; border-radius: 8px; text-decoration: none; font-weight: bold; border: none; cursor: pointer; margin-top: auto; }
    .btn-book:hover { background-color: #2c4a6e; color: white; }

    /* Timetable CSS */
    .timetable-container { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; margin-top: 15px; }
    .time-slot { padding: 10px; text-align: center; border: 1px solid #ccc; border-radius: 8px; cursor: pointer; font-weight: bold; transition: all 0.2s; user-select: none; display: flex; flex-direction: column; justify-content: center; align-items: center; gap: 5px; }
    .time-slot span.time-range { font-size: 12px; font-weight: normal; }
    
    /* Colors */
    .time-slot.available { background: #d4edda; border-color: #c3e6cb; color: #155724; }
    .time-slot.available:hover { background: #c3e6cb; transform: scale(1.05); }
    .time-slot.booked { background: #f8d7da; border-color: #f5c6cb; color: #721c24; cursor: not-allowed; text-decoration: line-through; }
    .time-slot.maintenance { background: #fff3cd; border-color: #ffeeba; color: #856404; cursor: not-allowed; font-style: italic; }
    .time-slot.selected { background: #1b2d45; border-color: #1b2d45; color: white; transform: scale(1.05); }
    .time-slot.past { background: #eee; border-color: #ccc; color: #999; cursor: not-allowed; opacity: 0.6; text-decoration: line-through; }
</style>

<div class="page-header">
    <h1>Facility Booking</h1>
    <p>Start typing to search instantly, select how many users need a room (1–20), or click a category below.</p>
</div>

<?php showMessage(); ?>

<!-- STEP 1 & 2: REACTIVE SEARCH, CAPACITY FIT FILTER (1-20) & CATEGORY BROWSE -->
<section class="content-section">
    <h2>Find & Book a Facility</h2>
    
    <!-- Live Search & Filter Bar -->
    <div style="display: flex; gap: 10px; margin-bottom: 15px; flex-wrap: wrap;">
        <input type="text" id="liveSearchInput" placeholder="Search facilities" value="<?= e($initialSearch) ?>" oninput="applyFilters()" style="flex: 2; min-width: 240px; padding: 10px 15px; border: 1px solid #ccc; border-radius: 8px;">
        
        <select id="categoryFilter" onchange="onCategoryDropdownChange()" style="flex: 1; min-width: 170px; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            <option value="">All Categories</option>
            <option value="Private Study Room" <?= $initialType === 'Private Study Room' ? 'selected' : '' ?>>📖 Private Study Room</option>
            <option value="Discussion Room" <?= $initialType === 'Discussion Room' ? 'selected' : '' ?>>🗣️ Discussion Room</option>
            <option value="IT Computer Lab" <?= $initialType === 'IT Computer Lab' ? 'selected' : '' ?>>💻 IT Computer Lab</option>
        </select>

        <!-- Capacity Dropdown (1 to 20 users: shows facilities that can fit at least the chosen count) -->
        <select id="capacityFilter" onchange="applyFilters()" style="flex: 1; min-width: 170px; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            <option value="0">Number of Users (Any)</option>
            <?php for ($u = 1; $u <= 20; $u++): ?>
                <option value="<?= $u ?>" <?= $initialCapacity === $u ? 'selected' : '' ?>>
                    👥 <?= $u ?> <?= $u === 1 ? 'User' : 'Users' ?>
                </option>
            <?php endfor; ?>
        </select>

        <button type="button" id="clearFiltersBtn" onclick="clearAllFilters()" style="display: none; background:#eee; color:#333; padding: 10px 18px; border: 1px solid #ccc; border-radius: 8px; cursor: pointer; font-weight: bold;">Clear</button>
    </div>

    <!-- One-Click Toggle Category Quick Pills (Click 2nd time to unselect) -->
    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 25px;">
        <span style="font-size: 14px; font-weight: bold; color: #555;">Quick Categories:</span>
        <button type="button" class="quick-pill" data-category="Private Study Room" onclick="toggleQuickCategory(this)">📖 Private</button>
        <button type="button" class="quick-pill" data-category="Discussion Room" onclick="toggleQuickCategory(this)">🗣️ Discussion</button>
        <button type="button" class="quick-pill" data-category="IT Computer Lab" onclick="toggleQuickCategory(this)">💻 Computer Lab</button>
    </div>

    <!-- DEFAULT CATEGORY CARDS (Shown when no search/filter/pill is active) -->
    <div id="defaultCategoryCards" class="category-grid">
        <div class="category-card" onclick="selectCategoryFromCard('Private Study Room')">
            <span class="category-icon">📖</span>
            <div class="category-title">Private Study Room</div>
            <div class="category-desc">Quiet space for individual study. (Max 2 pax)</div>
            <span class="btn-book" style="background: #e9ecef; color: #1b2d45;">View Rooms</span>
        </div>
        <div class="category-card" onclick="selectCategoryFromCard('Discussion Room')">
            <span class="category-icon">🗣️</span>
            <div class="category-title">Discussion Room</div>
            <div class="category-desc">Perfect for group projects and meetings. (Max 10 pax)</div>
            <span class="btn-book" style="background: #e9ecef; color: #1b2d45;">View Rooms</span>
        </div>
        <div class="category-card" onclick="selectCategoryFromCard('IT Computer Lab')">
            <span class="category-icon">💻</span>
            <div class="category-title">IT Computer Lab</div>
            <div class="category-desc">Fully equipped computer labs for tech work. (Max 50 pax)</div>
            <span class="btn-book" style="background: #e9ecef; color: #1b2d45;">View Rooms</span>
        </div>
    </div>

    <!-- LIVE FILTERED FACILITY RESULTS -->
    <div id="filteredResultsWrapper" style="display: none;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
            <h3 id="resultsCountHeading" style="margin: 0;">Showing 0 Available Facility(s)</h3>
            <button type="button" onclick="clearAllFilters()" style="background: none; border: none; color: #1b2d45; font-size: 14px; text-decoration: underline; cursor: pointer;">← Back to All Categories</button>
        </div>

        <div id="facilityResultsGrid" class="facility-grid">
            <?php foreach ($facilities as $facility): ?>
                <?php 
                $searchableText = strtolower(
                    $facility['facility_name'] . ' ' . 
                    $facility['facility_type'] . ' ' . 
                    $facility['location'] . ' ' . 
                    ($facility['facility_description'] ?? '')
                );
                ?>
                <div class="facility-card" 
                     data-type="<?= e($facility['facility_type']) ?>" 
                     data-capacity="<?= (int)$facility['capacity'] ?>" 
                     data-search="<?= e($searchableText) ?>">
                    
                    <!-- IMAGE SLIDER START -->
                    <div class="slider-container">
                        <?php 
                        $images = array_filter([$facility['facility_image_file'], $facility['facility_image_file_2'], $facility['facility_image_file_3']], function($img) { return !empty($img) && file_exists($img); });
                        $imgCount = count($images);
                        ?>
                        <?php if ($imgCount > 0): ?>
                            <div class="slider-track" id="slider-<?= $facility['facility_id'] ?>">
                                <?php foreach ($images as $img): ?>
                                    <img src="<?= e($img) ?>" alt="" onclick="openZoom(this)" style="cursor: zoom-in;">
                                <?php endforeach; ?>
                            </div>
                            <?php if ($imgCount > 1): ?>
                                <button type="button" class="slider-btn prev" onclick="moveSlide('<?= $facility['facility_id'] ?>', -1, <?= $imgCount ?>)">❮</button>
                                <button type="button" class="slider-btn next" onclick="moveSlide('<?= $facility['facility_id'] ?>', 1, <?= $imgCount ?>)">❯</button>
                                <div class="slider-badge" id="badge-<?= $facility['facility_id'] ?>">1/<?= $imgCount ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div style="display:flex; align-items:center; justify-content:center; height:100%; color:#aaa;">No Image</div>
                        <?php endif; ?>
                    </div>
                    <!-- IMAGE SLIDER END -->

                    <div class="facility-info">
                        <span style="font-size: 12px; font-weight: bold; color: #2c4a6e; margin-bottom: 4px;"><?= e($facility['facility_type']) ?></span>
                        <h3 class="facility-title"><?= e($facility['facility_name']) ?></h3>
                        <div class="facility-meta">
                            <span>📍 <?= e($facility['location']) ?></span>
                            <span>👥 Max <?= e($facility['capacity']) ?></span>
                        </div>
                        <button type="button" onclick="selectFacility('<?= e($facility['facility_id']) ?>', '<?= e($facility['facility_name']) ?>')" class="btn-book">Select & Book</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <p id="noResultsMessage" style="display: none; color: #666; padding: 20px; background: #f8f9fa; border-radius: 8px; margin-top: 15px;">
            No facilities result match your filters. Try entering again or clearing filters.
        </p>
    </div>
</section>

<!-- STEP 3: BOOKING FORM & SCHEDULE -->
<section class="content-section" id="book-section" style="display: none; background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.05);">
    
    <div style="border-bottom: 2px solid #eee; padding-bottom: 15px; margin-bottom: 20px;">
        <h2 style="margin: 0; color: #1b2d45;">Book: <span id="display_facility_name" style="color: #d9534f;"></span></h2>
        <p style="color: #666; margin-top: 5px;">Select a date to view the 1-hour schedule (7:00 AM - 7:00 PM). Max 3 hours per day.</p>
    </div>

    <div id="booking-error-msg" style="display: none; margin-bottom: 15px; color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 10px; border-radius: 6px;">
        You can only select a maximum of 3 hours per day.
    </div>

    <form method="POST" id="bookingForm" action="facility_booking.php">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="book">
        
        <input type="hidden" id="selected_facility_id" name="facility_id" required>
        <input type="hidden" id="selected_date" name="booking_date" required>
        <input type="hidden" id="selected_start_time" name="start_time" required>
        <input type="hidden" id="selected_end_time" name="end_time" required>

        <div style="display: flex; align-items: center; gap: 15px; background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 25px;">
            <label for="booking_date_input" style="font-weight: bold; color: #333; margin: 0; white-space: nowrap;">📅 Select Date:</label>
            <input type="date" id="booking_date_input" min="<?= date('Y-m-d') ?>" required style="padding: 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 16px; flex-grow: 1; max-width: 250px;">
        </div>

        <div style="display: flex; gap: 20px; margin-bottom: 15px; font-size: 14px; font-weight: bold; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 5px;"><div style="width: 15px; height: 15px; background: #d4edda; border: 1px solid #c3e6cb; border-radius: 3px;"></div> Available</div>
            <div style="display: flex; align-items: center; gap: 5px;"><div style="width: 15px; height: 15px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 3px;"></div> Booked</div>
            <div style="display: flex; align-items: center; gap: 5px;"><div style="width: 15px; height: 15px; background: #fff3cd; border: 1px solid #ffeeba; border-radius: 3px;"></div> Under Maintenance</div>
            <div style="display: flex; align-items: center; gap: 5px;"><div style="width: 15px; height: 15px; background: #eee; border: 1px solid #ccc; border-radius: 3px;"></div> Passed</div>
        </div>

        <div class="form-group">
            <div class="timetable-container" id="timetable" style="min-height: 100px; display: flex; align-items: center; justify-content: center; background: #fafafa; border: 2px dashed #e0e0e0; border-radius: 8px; padding: 20px; margin-top: 10px;">
                <p style="color: #888; text-align: center; margin: 0; font-style: italic;">Please select a date above to load the schedule.</p>
            </div>
        </div>

        <div style="text-align: right; margin-top: 20px;">
            <button type="submit" class="btn btn-primary" id="submit-btn" disabled style="padding: 12px 30px; font-size: 16px;">Confirm Booking</button>
        </div>
    </form>
</section>

<script>

// Facility booking filter

function toggleQuickCategory(pillBtn) {
    const clickedCategory = pillBtn.dataset.category;
    const dropdown = document.getElementById('categoryFilter');

    // If clicked a second time (already active), unselect it
    if (dropdown.value === clickedCategory) {
        dropdown.value = '';
    } else {
        dropdown.value = clickedCategory;
    }

    syncQuickPills();
    applyFilters();
}

function selectCategoryFromCard(category) {
    document.getElementById('categoryFilter').value = category;
    syncQuickPills();
    applyFilters();
}

function onCategoryDropdownChange() {
    syncQuickPills();
    applyFilters();
}

function syncQuickPills() {
    const currentCategory = document.getElementById('categoryFilter').value;
    document.querySelectorAll('.quick-pill').forEach(pill => {
        if (pill.dataset.category === currentCategory && currentCategory !== '') {
            pill.classList.add('active');
        } else {
            pill.classList.remove('active');
        }
    });
}

function applyFilters() {
    const searchRaw = document.getElementById('liveSearchInput').value.trim().toLowerCase();
    const selectedCategory = document.getElementById('categoryFilter').value;
    const requiredUsers = parseInt(document.getElementById('capacityFilter').value, 10) || 0;

    const isFiltering = (searchRaw !== '' || selectedCategory !== '' || requiredUsers > 0);

    const defaultCards = document.getElementById('defaultCategoryCards');
    const resultsWrapper = document.getElementById('filteredResultsWrapper');
    const clearBtn = document.getElementById('clearFiltersBtn');

    // Update form action so submitting a booking keeps the current category selected
    const bookingForm = document.getElementById('bookingForm');
    if (bookingForm) {
        bookingForm.action = selectedCategory ? `facility_booking.php?type=${encodeURIComponent(selectedCategory)}` : 'facility_booking.php';
    }

    if (!isFiltering) {
        defaultCards.style.display = 'grid';
        resultsWrapper.style.display = 'none';
        clearBtn.style.display = 'none';
        document.getElementById('book-section').style.display = 'none';
        return;
    }

    defaultCards.style.display = 'none';
    resultsWrapper.style.display = 'block';
    clearBtn.style.display = 'inline-block';

    // Split search input into words so partial typing like "pr" or "dis" matches immediately
    const searchWords = searchRaw.split(/\s+/).filter(Boolean);
    const cards = document.querySelectorAll('#facilityResultsGrid .facility-card');
    let visibleCount = 0;

    cards.forEach(card => {
        const cardType = card.dataset.type;
        const cardMaxCapacity = parseInt(card.dataset.capacity, 10);
        const cardSearchData = card.dataset.search;

        const matchesCategory = (selectedCategory === '' || cardType === selectedCategory);
        // Show facility as long as its max capacity can fit the selected number of users
        const canFitUsers = (requiredUsers === 0 || cardMaxCapacity >= requiredUsers);
        const matchesSearch = (searchWords.length === 0 || searchWords.some(word => cardSearchData.includes(word)));

        if (matchesCategory && canFitUsers && matchesSearch) {
            card.style.display = 'flex';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    document.getElementById('resultsCountHeading').textContent = `Showing ${visibleCount} Available Facility(s)`;
    document.getElementById('noResultsMessage').style.display = (visibleCount === 0) ? 'block' : 'none';
}

function clearAllFilters() {
    document.getElementById('liveSearchInput').value = '';
    document.getElementById('categoryFilter').value = '';
    document.getElementById('capacityFilter').value = '0';
    syncQuickPills();
    applyFilters();
}


document.addEventListener('DOMContentLoaded', function() {
    syncQuickPills();
    applyFilters();
});


// SLIDER 

const sliderStates = {};

function moveSlide(facilityId, direction, totalImages) {
    if (!sliderStates[facilityId]) {
        sliderStates[facilityId] = 0; 
    }
    
    sliderStates[facilityId] += direction;
    
    if (sliderStates[facilityId] < 0) {
        sliderStates[facilityId] = totalImages - 1;
    } else if (sliderStates[facilityId] >= totalImages) {
        sliderStates[facilityId] = 0;
    }
    
    const track = document.getElementById(`slider-${facilityId}`);
    track.style.transform = `translateX(-${sliderStates[facilityId] * 100}%)`;
    
    const badge = document.getElementById(`badge-${facilityId}`);
    if (badge) {
        badge.textContent = `${sliderStates[facilityId] + 1}/${totalImages}`;
    }
}


// BOOKING FORM 

function selectFacility(id, name) {
    document.getElementById('book-section').style.display = 'block';
    document.getElementById('selected_facility_id').value = id;
    document.getElementById('display_facility_name').textContent = name;
    
    const timetable = document.getElementById('timetable');
    timetable.innerHTML = '<p style="color: #888; text-align: center; margin: 0; font-style: italic;">Please select a date above to load the schedule.</p>';
    timetable.style.display = 'flex';
    
    document.getElementById('selected_date').value = '';
    document.getElementById('booking_date_input').value = '';
    document.getElementById('selected_start_time').value = '';
    document.getElementById('selected_end_time').value = '';
    document.getElementById('submit-btn').disabled = true;
    document.getElementById('booking-error-msg').style.display = 'none';

    document.getElementById('book-section').scrollIntoView({ behavior: 'smooth' });
}

const startHour = 7;  
const endHour = 19;   
let selectedSlots = [];

document.getElementById('booking_date_input')?.addEventListener('change', function() {
    const facilityId = document.getElementById('selected_facility_id').value;
    const date = this.value;
    
    if (!facilityId || !date) return;

    document.getElementById('selected_date').value = date;
    document.getElementById('booking-error-msg').style.display = 'none';
    
    const timetable = document.getElementById('timetable');
    timetable.style.display = 'grid';
    timetable.innerHTML = '<p style="color: #888; grid-column: 1 / -1; text-align: center;">Loading schedule...</p>';
    
    fetch(`facility_booking.php?get_schedule=true&facility_id=${facilityId}&date=${date}`)
        .then(response => response.json())
        .then(data => {
            const facilityStatus = data.status;
            const bookedTimes = data.bookings.map(b => ({
                start: parseInt(b.start_time.split(':')[0]),
                end: parseInt(b.end_time.split(':')[0])
            }));

            const today = new Date();
            const todayString = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');
            const isToday = (date === todayString);
            const currentHour = today.getHours(); 

            let html = '';
            for (let i = startHour; i < endHour; i++) {
                const ampmStart = i >= 12 ? 'PM' : 'AM';
                const displayStart = i > 12 ? i - 12 : i;
                const timeStart = `${displayStart}:00 ${ampmStart}`;

                const nextHour = i + 1;
                const ampmEnd = nextHour >= 12 ? 'PM' : 'AM';
                const displayEnd = nextHour > 12 ? nextHour - 12 : nextHour;
                const timeEnd = `${displayEnd}:00 ${ampmEnd}`;

                const timeRange = `${timeStart} - ${timeEnd}`;
                const timeString = `${i.toString().padStart(2, '0')}:00`;
                const nextTimeString = `${nextHour.toString().padStart(2, '0')}:00`;

                const isPast = isToday && (i <= currentHour);

                if (facilityStatus === 'Under Maintenance' || facilityStatus === 'Closed') {
                    html += `<div class="time-slot maintenance">${timeStart}<span class="time-range">${timeRange}</span></div>`;
                } 
                else if (bookedTimes.some(b => i >= b.start && i < b.end)) {
                    html += `<div class="time-slot booked">${timeStart}<span class="time-range">${timeRange}</span></div>`;
                } 
                else if (isPast) {
                    html += `<div class="time-slot past">${timeStart}<span class="time-range">${timeRange}</span></div>`;
                }
                else {
                    html += `<div class="time-slot available" data-time="${timeString}" data-end="${nextTimeString}" onclick="toggleSlot(this)">
                                ${timeStart}<span class="time-range">${timeRange}</span>
                             </div>`;
                }
            }
            timetable.innerHTML = html;
            selectedSlots = []; 
            updateSubmitButton();
        })
        .catch(err => {
            timetable.innerHTML = '<p style="color:red; grid-column: 1 / -1; text-align: center;">Error loading schedule.</p>';
        });
});

function toggleSlot(element) {
    const time = element.dataset.time;
    const end = element.dataset.end;
    const errorMsg = document.getElementById('booking-error-msg');

    if (element.classList.contains('selected')) {
        element.classList.remove('selected');
        selectedSlots = selectedSlots.filter(s => s.start !== time);
        errorMsg.style.display = 'none';
    } else {
        if (selectedSlots.length >= 3) {
            errorMsg.style.display = 'block';
            return;
        }
        errorMsg.style.display = 'none';
        element.classList.add('selected');
        selectedSlots.push({ start: time, end: end });
    }
    updateSubmitButton();
}

function updateSubmitButton() {
    const btn = document.getElementById('submit-btn');
    if (selectedSlots.length > 0) {
        selectedSlots.sort((a, b) => a.start.localeCompare(b.start));
        document.getElementById('selected_start_time').value = selectedSlots[0].start;
        document.getElementById('selected_end_time').value = selectedSlots[selectedSlots.length - 1].end;
        btn.disabled = false;
    } else {
        document.getElementById('selected_start_time').value = '';
        document.getElementById('selected_end_time').value = '';
        btn.disabled = true;
    }
}
</script>

<!-- STEP 4: MY BOOKING HISTORY -->
<section class="content-section">
    <h2>My Booking History</h2>

    <form method="GET" action="facility_booking.php" style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; background: #f8f9fa; padding: 15px; border-radius: 8px;">
        <div style="flex: 1; min-width: 150px;">
            <label style="font-size: 13px; font-weight: bold;">Date</label>
            <input type="date" name="history_date" value="<?= e($historyDate) ?>" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
        </div>
        <div style="flex: 1; min-width: 150px;">
            <label style="font-size: 13px; font-weight: bold;">Facility</label>
            <select name="history_facility" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
                <option value="">All Facilities</option>
                <?php foreach ($allFacilities as $f): ?>
                    <option value="<?= e($f['facility_id']) ?>" <?= $historyFacility === $f['facility_id'] ? 'selected' : '' ?>>
                        <?= e($f['facility_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="flex: 1; min-width: 150px;">
            <label style="font-size: 13px; font-weight: bold;">Status</label>
            <select name="history_status" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 6px;">
                <option value="">All Statuses</option>
                <option value="Booked" <?= $historyStatus === 'Booked' ? 'selected' : '' ?>>Booked</option>
                <option value="Completed" <?= $historyStatus === 'Completed' ? 'selected' : '' ?>>Completed</option>
                <option value="Cancelled" <?= $historyStatus === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
            </select>
        </div>
        <div style="display: flex; align-items: flex-end; gap: 10px;">
            <button type="submit" class="btn btn-primary" style="padding: 8px 15px;">Search</button>
            <a href="facility_booking.php" class="btn btn-secondary" style="background: #e0e0e0; color: #333; padding: 8px 15px; text-decoration: none; border-radius: 6px;">Clear</a>
        </div>
    </form>

    <?php if (count($bookings) > 0): ?>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Facility</th>
                        <th>Location</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $booking): ?>
                        <?php
                        $bookingStart = strtotime($booking['booking_date'] . ' ' . $booking['start_time']);
                        $bookingEnd = strtotime($booking['booking_date'] . ' ' . $booking['end_time']);
                        $displayStatus = ($booking['booking_status'] === 'Booked' && $bookingEnd <= time()) ? 'Completed' : $booking['booking_status'];
                        ?>
                        <tr>
                            <td><?= e($booking['booking_id']) ?></td>
                            <td><?= e($booking['facility_name']) ?></td>
                            <td><?= e($booking['location']) ?></td>
                            <td><?= e(formatDate($booking['booking_date'])) ?></td>
                            <td><?= e(substr($booking['start_time'], 0, 5)) ?> - <?= e(substr($booking['end_time'], 0, 5)) ?></td>
                            <td><?= e($displayStatus) ?></td>
                            <td>
                                <?php if ($booking['booking_status'] !== 'Cancelled' && $bookingStart > time()): ?>
                                    <form method="POST" action="facility_booking.php<?= !empty($initialType) ? '?type=' . urlencode($initialType) : '' ?>" data-confirm="Are you sure you want to cancel?" data-confirm-title="Cancel Booking" data-confirm-ok="Yes, Cancel" data-confirm-danger>
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="booking_id" value="<?= e($booking['booking_id']) ?>">
                                        <button type="submit" class="btn btn-danger">Cancel</button>
                                    </form>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p>You have not made any facility bookings.</p>
    <?php endif; ?>
</section>

<!-- IMAGE ZOOM MODAL WITH NAVIGATION ARROWS -->
<div id="imageZoomModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.9); z-index: 9999; align-items: center; justify-content: center; user-select: none;" onclick="closeZoom()">
    <span style="position: absolute; top: 20px; right: 30px; color: white; font-size: 40px; font-weight: bold; cursor: pointer; z-index: 10001;" onclick="closeZoom()">&times;</span>
    
    <!-- Left Arrow -->
    <button id="zoomPrevBtn" onclick="changeZoomSlide(-1, event)" style="position: absolute; left: 20px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.2); color: white; border: none; border-radius: 50%; width: 50px; height: 50px; font-size: 24px; cursor: pointer; z-index: 10001;">❮</button>
    
    <img id="zoomedImage" src="" alt="Zoomed Image" onclick="event.stopPropagation()" style="max-width: 85%; max-height: 85%; object-fit: contain; box-shadow: 0 0 20px rgba(0,0,0,0.5); border-radius: 8px; cursor: default;">
    
    <!-- Right Arrow -->
    <button id="zoomNextBtn" onclick="changeZoomSlide(1, event)" style="position: absolute; right: 20px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.2); color: white; border: none; border-radius: 50%; width: 50px; height: 50px; font-size: 24px; cursor: pointer; z-index: 10001;">❯</button>
    
    <!-- Image Counter Badge -->
    <div id="zoomCounter" style="position: absolute; bottom: 20px; color: white; background: rgba(0,0,0,0.6); padding: 6px 14px; border-radius: 15px; font-size: 14px;"></div>
</div>

<script>
    let currentZoomImages = [];
    let currentZoomIndex = 0;

    function openZoom(imgElement) {
        const track = imgElement.closest('.slider-track');
        const imgs = Array.from(track.querySelectorAll('img'));
        
        currentZoomImages = imgs.map(img => img.src);
        currentZoomIndex = imgs.indexOf(imgElement);
        
        updateZoomDisplay();
        document.getElementById('imageZoomModal').style.display = 'flex';
    }

    function changeZoomSlide(direction, event) {
        if (event) event.stopPropagation();
        if (currentZoomImages.length <= 1) return;

        currentZoomIndex += direction;
        if (currentZoomIndex < 0) {
            currentZoomIndex = currentZoomImages.length - 1;
        } else if (currentZoomIndex >= currentZoomImages.length) {
            currentZoomIndex = 0;
        }
        updateZoomDisplay();
    }

    function updateZoomDisplay() {
        document.getElementById('zoomedImage').src = currentZoomImages[currentZoomIndex];
        
        const hasMultiple = currentZoomImages.length > 1;
        document.getElementById('zoomPrevBtn').style.display = hasMultiple ? 'block' : 'none';
        document.getElementById('zoomNextBtn').style.display = hasMultiple ? 'block' : 'none';
        
        const counter = document.getElementById('zoomCounter');
        counter.style.display = hasMultiple ? 'block' : 'none';
        counter.textContent = `${currentZoomIndex + 1} / ${currentZoomImages.length}`;
    }

    function closeZoom() {
        document.getElementById('imageZoomModal').style.display = 'none';
    }

    document.addEventListener('keydown', function(e) {
        const modal = document.getElementById('imageZoomModal');
        if (modal.style.display === 'flex') {
            if (e.key === 'ArrowLeft') changeZoomSlide(-1);
            if (e.key === 'ArrowRight') changeZoomSlide(1);
            if (e.key === 'Escape') closeZoom();
        }
    });
</script>

<?php require_once 'includes/footer.php'; ?>
