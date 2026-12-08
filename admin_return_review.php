<?php

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';
require_once 'includes/id_generator.php';

requireLogin();

// Only Admin can access this page.
if ($_SESSION['role'] !== 'Admin') {
    setError('Access denied. Admin only.');
    redirect('dashboard.php');
}

/*
|--------------------------------------------------------------------------
| Book Return (at the counter)
|--------------------------------------------------------------------------
| Users return books OFFLINE at the library counter. The Admin finds the
| loan here, checks the book and records the result:
|
|   On-time  -> no penalty
|   Overdue  -> penalty per day late
|   Damaged  -> book price + any overdue penalty
|
| The return date is today (the day the book is handed in). Old "Pending"
| return requests made before this change are listed too and keep their
| original request date.
*/

$pageTitle = 'Return Book Review';

// Penalty rate comes from config/app.php
$penaltyPerDay = (float) appConfig('penalty_per_day', 1.00);


/*
|--------------------------------------------------------------------------
| Record a Return
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $loanId       = trim($_POST['loan_id'] ?? '');
    $returnStatus = trim($_POST['return_status'] ?? '');

    $allowedStatuses = [
        'On-time',
        'Overdue',
        'Damaged'
    ];

    if (
        $loanId === '' ||
        !in_array($returnStatus, $allowedStatuses, true)
    ) {
        setError('Invalid return information.');
        redirect('admin_return_review.php');
    }

    try {

        $pdo->beginTransaction();


        /*
        |----------------------------------------------------------------------
        | Get the Loan (and an old Pending return request, if any)
        |----------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                l.loan_id,
                l.book_id,
                l.due_date,

                r.return_id,
                r.return_date,
                r.return_status,

                b.title,
                b.book_price,
                b.book_quantity

            FROM Loan l

            INNER JOIN Book b
                ON l.book_id = b.book_id

            LEFT JOIN `Return` r
                ON l.loan_id = r.loan_id

            WHERE l.loan_id = ?

            FOR UPDATE
        ");

        $stmt->execute([$loanId]);

        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record) {
            throw new Exception('Loan record not found.');
        }

        if ($record['return_id'] !== null && $record['return_status'] !== 'Pending') {
            throw new Exception('This book has already been returned.');
        }


        /*
        |----------------------------------------------------------------------
        | Return Date and Overdue Days
        |----------------------------------------------------------------------
        */

        // Handed in today, unless an old request already has a date.
        $returnDateValue = $record['return_date'] ?? date('Y-m-d');

        $returnDate = new DateTime($returnDateValue);
        $dueDate    = new DateTime($record['due_date']);

        $overdueDays = 0;

        if ($returnDate > $dueDate) {
            $overdueDays = (int) $dueDate->diff($returnDate)->days;
        }

        $overduePenalty = $overdueDays * $penaltyPerDay;


        /*
        |----------------------------------------------------------------------
        | Validate Selected Status
        |----------------------------------------------------------------------
        */

        if ($returnStatus === 'On-time' && $overdueDays > 0) {
            throw new Exception('This book is overdue. It cannot be marked as On-time.');
        }

        if ($returnStatus === 'Overdue' && $overdueDays <= 0) {
            throw new Exception('This book is not overdue based on its return date.');
        }


        /*
        |----------------------------------------------------------------------
        | Calculate Final Penalty
        |----------------------------------------------------------------------
        */

        $bookPrice = (float) ($record['book_price'] ?? 0);

        if ($returnStatus === 'On-time') {

            $penaltyAmount = 0;

        } elseif ($returnStatus === 'Overdue') {

            $penaltyAmount = $overduePenalty;

        } else {

            // Damaged: Book Price + Overdue Penalty.
            if ($record['book_price'] === null || $bookPrice <= 0) {
                throw new Exception(
                    'Book price is missing or invalid. Please update the book price before recording a damaged book.'
                );
            }

            $penaltyAmount = $bookPrice + $overduePenalty;
        }


        /*
        |----------------------------------------------------------------------
        | Save the Return
        |----------------------------------------------------------------------
        */

        if ($record['return_id'] === null) {

            // Normal case: book handed in at the counter today.
            $returnId = generateReturnId($pdo);

            $stmt = $pdo->prepare("
                INSERT INTO `Return`
                (
                    return_id,
                    loan_id,
                    return_date,
                    return_status
                )
                VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $returnId,
                $loanId,
                $returnDateValue,
                $returnStatus
            ]);

        } else {

            // Old Pending request from before the counter flow.
            $returnId = $record['return_id'];

            $stmt = $pdo->prepare("
                UPDATE `Return`
                SET return_status = ?
                WHERE return_id = ?
                AND return_status = 'Pending'
            ");

            $stmt->execute([
                $returnStatus,
                $returnId
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception('Unable to update return status.');
            }
        }


        /*
        |----------------------------------------------------------------------
        | Create Penalty Record
        |----------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT penalty_id
            FROM Penalty
            WHERE return_id = ?
            LIMIT 1
        ");

        $stmt->execute([$returnId]);

        if ($stmt->fetch()) {
            throw new Exception('A penalty record already exists for this return.');
        }

        if ($penaltyAmount > 0) {

            $penaltyId = generatePenaltyId($pdo);

            $stmt = $pdo->prepare("
                INSERT INTO Penalty
                (
                    penalty_id,
                    return_id,
                    overdue_days,
                    penalty_amount,
                    penalty_status,
                    payment_date
                )
                VALUES (?, ?, ?, ?, 'Unpaid', NULL)
            ");

            $stmt->execute([
                $penaltyId,
                $returnId,
                $overdueDays,
                $penaltyAmount
            ]);
        }


        /*
        |----------------------------------------------------------------------
        | Update Book Status
        |----------------------------------------------------------------------
        */

        if ($returnStatus === 'Damaged') {

            // Damaged book is placed Under Repair.
            $newBookStatus = 'Under Repair';

        } else {

            // Count other books still out on loan.
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM Loan l
                LEFT JOIN `Return` r
                    ON l.loan_id = r.loan_id
                WHERE l.book_id = ?
                AND (
                    r.return_id IS NULL
                    OR r.return_status = 'Pending'
                )
            ");

            $stmt->execute([$record['book_id']]);

            $borrowedQuantity = (int) $stmt->fetchColumn();
            $totalQuantity    = (int) $record['book_quantity'];

            $newBookStatus = ($borrowedQuantity >= $totalQuantity)
                ? 'Borrowed'
                : 'Available';
        }

        $stmt = $pdo->prepare("
            UPDATE Book
            SET book_status = ?
            WHERE book_id = ?
        ");

        $stmt->execute([
            $newBookStatus,
            $record['book_id']
        ]);


        $pdo->commit();


        /*
        |----------------------------------------------------------------------
        | Success Message
        |----------------------------------------------------------------------
        */

        $bookText = '"' . $record['title'] . '" (' . $loanId . ')';

        if ($returnStatus === 'On-time') {

            setSuccess('Return recorded for ' . $bookText . '. Status: Returned on time. No penalty.');

        } elseif ($returnStatus === 'Overdue') {

            setSuccess(
                'Return recorded for ' . $bookText . '. '
                . 'Overdue: ' . $overdueDays . ' day(s). '
                . 'Penalty: ' . formatCurrency($penaltyAmount)
            );

        } else {

            setSuccess(
                'Return recorded for ' . $bookText . '. Status: Damaged. '
                . 'Book Price: ' . formatCurrency($bookPrice) . '. '
                . 'Overdue Penalty: ' . formatCurrency($overduePenalty) . '. '
                . 'Total Compensation: ' . formatCurrency($penaltyAmount)
            );
        }

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Admin return review error: ' . $e->getMessage());

        if ($e instanceof PDOException) {
            setError('Database error. Unable to record this return.');
        } else {
            setError($e->getMessage());
        }
    }

    redirect('admin_return_review.php');
}


/*
|--------------------------------------------------------------------------
| Books Still on Loan
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        l.loan_id,
        l.user_id,
        l.book_id,
        l.loan_date,
        l.due_date,

        r.return_id,
        r.return_date,

        u.full_name,
        u.email,

        b.title,
        b.book_price,
        b.book_image_file,
        b.book_image_file_2,
        b.book_image_file_3

    FROM Loan l

    INNER JOIN `User` u
        ON l.user_id = u.user_id

    INNER JOIN Book b
        ON l.book_id = b.book_id

    LEFT JOIN `Return` r
        ON l.loan_id = r.loan_id

    WHERE r.return_id IS NULL
    OR r.return_status = 'Pending'

    ORDER BY l.due_date ASC, l.loan_id ASC
");

$activeLoans = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Recently Returned (last 10)
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        r.return_id,
        r.return_date,
        r.return_status,
        l.loan_id,
        l.due_date,
        u.full_name,
        b.title,
        p.penalty_amount,
        p.penalty_status
    FROM `Return` r
    INNER JOIN Loan l
        ON r.loan_id = l.loan_id
    INNER JOIN `User` u
        ON l.user_id = u.user_id
    INNER JOIN Book b
        ON l.book_id = b.book_id
    LEFT JOIN Penalty p
        ON r.return_id = p.return_id
    WHERE r.return_status <> 'Pending'
    ORDER BY r.return_date DESC, r.return_id DESC
    LIMIT 10
");

$recentReturns = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Summary
|--------------------------------------------------------------------------
*/

$totalOnLoan  = count($activeLoans);
$totalOverdue = 0;

foreach ($activeLoans as $loan) {
    if (date('Y-m-d') > $loan['due_date']) {
        $totalOverdue++;
    }
}

require_once 'includes/header.php';

?>

<div class="page-header">
    <h1>Book Return (Counter)</h1>
    <p>
        When a user hands in a book at the counter, find the loan below,
        check the book and record the result.
    </p>
</div>

<?php showMessage(); ?>

<div class="dashboard-grid">

    <div class="dashboard-card">
        <h3>Books on Loan</h3>
        <p class="dashboard-number"><?= e($totalOnLoan) ?></p>
    </div>

    <div class="dashboard-card">
        <h3>Overdue</h3>
        <p class="dashboard-number"><?= e($totalOverdue) ?></p>
    </div>

</div>

<section class="content-section">

    <h2>Books Currently on Loan</h2>

    <?php if (!empty($activeLoans)): ?>

        <div class="search-form" role="search">
            <input type="search"
                   id="loanSearch"
                   placeholder="Search by Loan ID, user name, user ID, book ID or title"
                   aria-label="Search loans">
        </div>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>Photo</th>
                        <th>Loan ID</th>
                        <th>User</th>
                        <th>Book</th>
                        <th>Book Price</th>
                        <th>Loan Date</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th>Record Return</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($activeLoans as $loan): ?>

                        <?php
                        // Overdue days if the book is handed in today
                        // (or on the date of an old Pending request).
                        $handInDate = new DateTime($loan['return_date'] ?? 'today');
                        $dueDate    = new DateTime($loan['due_date']);
                        $previewOverdueDays = $handInDate > $dueDate
                            ? (int) $dueDate->diff($handInDate)->days
                            : 0;

                        $searchText = strtolower(
                            $loan['loan_id'] . ' ' . $loan['user_id'] . ' ' . $loan['full_name'] . ' '
                            . $loan['email'] . ' ' . $loan['book_id'] . ' ' . $loan['title']
                        );
                        ?>

                        <tr data-search="<?= e($searchText) ?>">

                            <td>
                                <?= photoThumb(recordPhotos($loan, 'book_image_file'), $loan['title']) ?>
                            </td>

                            <td><?= e($loan['loan_id']) ?></td>

                            <td>
                                <?= e($loan['full_name']) ?><br>
                                <small><?= e($loan['user_id']) ?></small>
                            </td>

                            <td>
                                <?= e($loan['title']) ?><br>
                                <small><?= e($loan['book_id']) ?></small>
                            </td>

                            <td><?= e(formatCurrency($loan['book_price'] ?? 0)) ?></td>

                            <td><?= e(formatDate($loan['loan_date'])) ?></td>

                            <td><?= e(formatDate($loan['due_date'])) ?></td>

                            <td>
                                <?php if ($previewOverdueDays > 0): ?>
                                    <span class="status status-overdue">Overdue</span><br>
                                    <small>
                                        <?= e($previewOverdueDays) ?> day(s) ·
                                        <?= e(formatCurrency($previewOverdueDays * $penaltyPerDay)) ?>
                                    </small>
                                <?php else: ?>
                                    <span class="status status-onloan">On Loan</span>
                                <?php endif; ?>

                                <?php if ($loan['return_id'] !== null): ?>
                                    <br><small>Requested <?= e(formatDate($loan['return_date'])) ?></small>
                                <?php endif; ?>
                            </td>

                            <td>
                                <form
                                    method="POST"
                                    action="admin_return_review.php"
                                    data-confirm="Record the return of &quot;<?= e($loan['title']) ?>&quot; (<?= e($loan['loan_id']) ?>)?"
                                    data-confirm-title="Record Return"
                                    data-confirm-ok="Record Return"
                                >

                                    <?= csrfField() ?>

                                    <input
                                        type="hidden"
                                        name="loan_id"
                                        value="<?= e($loan['loan_id']) ?>"
                                    >

                                    <div class="form-group">
                                        <select name="return_status" required aria-label="Book condition">
                                            <option value="">Select Condition</option>
                                            <option value="On-time" <?= $previewOverdueDays > 0 ? 'disabled' : '' ?>>
                                                Returned On-time
                                            </option>
                                            <option value="Overdue" <?= $previewOverdueDays <= 0 ? 'disabled' : '' ?>>
                                                Returned Overdue
                                            </option>
                                            <option value="Damaged">
                                                Damaged
                                            </option>
                                        </select>
                                    </div>

                                    <button type="submit" class="btn btn-primary">
                                        Record Return
                                    </button>

                                </form>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

            <p id="noLoanMatch" hidden>No loans match your search.</p>

        </div>

    <?php else: ?>

        <p>No books are on loan right now.</p>

    <?php endif; ?>

</section>

<section class="content-section">

    <h2>Recently Returned</h2>

    <?php if (!empty($recentReturns)): ?>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Return ID</th>
                        <th>Loan ID</th>
                        <th>User</th>
                        <th>Book</th>
                        <th>Returned On</th>
                        <th>Status</th>
                        <th>Penalty</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentReturns as $ret): ?>
                        <tr>
                            <td><?= e($ret['return_id']) ?></td>
                            <td><?= e($ret['loan_id']) ?></td>
                            <td><?= e($ret['full_name']) ?></td>
                            <td><?= e($ret['title']) ?></td>
                            <td><?= e(formatDate($ret['return_date'])) ?></td>
                            <td><?= loanStatusBadge($ret['return_status'], $ret['due_date']) ?></td>
                            <td>
                                <?php if ($ret['penalty_amount'] === null): ?>
                                    <small>No penalty</small>
                                <?php else: ?>
                                    <?= e(formatCurrency($ret['penalty_amount'])) ?>
                                    <small>(<?= e($ret['penalty_status']) ?>)</small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php else: ?>

        <p>No returns recorded yet.</p>

    <?php endif; ?>

</section>

<section class="content-section">

    <h2>Compensation Rules</h2>

    <table>
        <thead>
            <tr>
                <th>Return Status</th>
                <th>Compensation</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>On-time</td>
                <td>No penalty</td>
            </tr>
            <tr>
                <td>Overdue</td>
                <td><?= e(formatCurrency($penaltyPerDay)) ?> × Overdue Days</td>
            </tr>
            <tr>
                <td>Damaged</td>
                <td>Book Price + Overdue Penalty (if applicable)</td>
            </tr>
        </tbody>
    </table>

</section>

<script>
// Quick search in the loan table (no page reload).
(function () {
    const box = document.getElementById('loanSearch');
    if (!box) return;

    box.addEventListener('input', function () {
        const words = box.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        let shown = 0;

        document.querySelectorAll('tr[data-search]').forEach(function (row) {
            const match = words.every(function (w) { return row.dataset.search.includes(w); });
            row.hidden = !match;
            if (match) shown++;
        });

        document.getElementById('noLoanMatch').hidden = shown !== 0;
    });
})();
</script>

<?php require_once 'includes/footer.php'; ?>
