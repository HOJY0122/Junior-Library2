<?php

require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/icons.php';

requireLogin();

/*
|--------------------------------------------------------------------------
| My Loans
|--------------------------------------------------------------------------
| Books are returned at the library COUNTER (offline). The user does not
| submit a return here any more: the Admin checks the book and records the
| result on admin_return_review.php.
|
| This page only SHOWS the user every book they borrowed and its status:
| On Loan / Overdue / Returned / Returned Late / Damaged, plus any penalty.
*/

$pageTitle = 'My Loans';

$stmt = $pdo->prepare("
    SELECT
        l.loan_id,
        l.loan_date,
        l.due_date,

        b.book_id,
        b.title,
        b.author,
        b.book_image_file,
        b.book_image_file_2,
        b.book_image_file_3,

        r.return_id,
        r.return_date,
        r.return_status,

        p.penalty_id,
        p.overdue_days,
        p.penalty_amount,
        p.penalty_status

    FROM Loan l

    INNER JOIN Book b
        ON l.book_id = b.book_id

    LEFT JOIN `Return` r
        ON l.loan_id = r.loan_id

    LEFT JOIN Penalty p
        ON r.return_id = p.return_id

    WHERE l.user_id = ?

    ORDER BY
        (r.return_id IS NULL OR r.return_status = 'Pending') DESC,
        l.loan_date DESC,
        l.loan_id DESC
");

$stmt->execute([$_SESSION['user_id']]);

$loans = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| Summary
|--------------------------------------------------------------------------
*/

$onLoan   = 0;
$overdue  = 0;
$returned = 0;
$damaged  = 0;
$unpaid   = 0.0;

foreach ($loans as $loan) {

    [$label] = loanStatus($loan['return_status'], $loan['due_date']);

    if ($label === 'On Loan') {
        $onLoan++;
    } elseif ($label === 'Overdue') {
        $overdue++;
    } elseif ($label === 'Damaged') {
        $damaged++;
    } else {
        $returned++;
    }

    if ($loan['penalty_id'] !== null && $loan['penalty_status'] !== 'Paid') {
        $unpaid += (float) $loan['penalty_amount'];
    }
}

require_once 'includes/header.php';

?>

<div class="page-header">
    <h1>My Loans</h1>
    <p>See every book you borrowed and its return status.</p>
</div>

<?php showMessage(); ?>

<div class="info-note">
    <?= icon('return') ?>
    <span>
        <strong>How to return a book:</strong>
        bring it to the library counter before the due date.
        The librarian will check the book and update its status here
        (Returned, Returned Late or Damaged).
    </span>
</div>

<div class="dashboard-grid">

    <div class="dashboard-card">
        <h3>On Loan</h3>
        <p class="dashboard-number"><?= e($onLoan) ?></p>
    </div>

    <div class="dashboard-card">
        <h3>Overdue</h3>
        <p class="dashboard-number"><?= e($overdue) ?></p>
    </div>

    <div class="dashboard-card">
        <h3>Returned</h3>
        <p class="dashboard-number"><?= e($returned) ?></p>
    </div>

    <div class="dashboard-card">
        <h3>Damaged</h3>
        <p class="dashboard-number"><?= e($damaged) ?></p>
    </div>

</div>

<?php if ($unpaid > 0): ?>
    <div class="alert alert-error">
        <span>
            You have unpaid penalties of <strong><?= e(formatCurrency($unpaid)) ?></strong>.
            Use the <strong>Pay</strong> button below or go to
            <a href="payment_history.php">Payment History</a>.
        </span>
    </div>
<?php endif; ?>

<section class="content-section">

    <h2>My Borrowed Books</h2>

    <?php if (count($loans) > 0): ?>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>Photo</th>
                        <th>Book</th>
                        <th>Loan ID</th>
                        <th>Loan Date</th>
                        <th>Due Date</th>
                        <th>Returned On</th>
                        <th>Status</th>
                        <th>Penalty</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($loans as $loan): ?>

                        <?php
                        $isOut    = $loan['return_status'] === null || $loan['return_status'] === 'Pending';
                        $daysLate = 0;

                        if ($isOut && date('Y-m-d') > $loan['due_date']) {
                            $daysLate = (int) (new DateTime($loan['due_date']))->diff(new DateTime('today'))->days;
                        }
                        ?>

                        <tr>

                            <td>
                                <?= photoThumb(recordPhotos($loan, 'book_image_file'), $loan['title']) ?>
                            </td>

                            <td>
                                <strong><?= e($loan['title']) ?></strong><br>
                                <small><?= e($loan['author']) ?> · <?= e($loan['book_id']) ?></small>
                            </td>

                            <td><?= e($loan['loan_id']) ?></td>

                            <td><?= e(formatDate($loan['loan_date'])) ?></td>

                            <td>
                                <?= e(formatDate($loan['due_date'])) ?>
                                <?php if ($daysLate > 0): ?>
                                    <br><small style="color:var(--danger);"><?= e($daysLate) ?> day(s) late</small>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= $isOut ? '-' : e(formatDate($loan['return_date'])) ?>
                            </td>

                            <td>
                                <?= loanStatusBadge($loan['return_status'], $loan['due_date']) ?>
                            </td>

                            <td>
                                <?php if ($loan['penalty_id'] === null): ?>
                                    <?= $isOut ? '-' : '<small>No penalty</small>' ?>
                                <?php elseif ($loan['penalty_status'] === 'Paid'): ?>
                                    <?= e(formatCurrency($loan['penalty_amount'])) ?><br>
                                    <a href="receipt.php?id=<?= e(urlencode($loan['penalty_id'])) ?>"
                                       class="status status-available">Paid</a>
                                <?php else: ?>
                                    <?= e(formatCurrency($loan['penalty_amount'])) ?><br>
                                    <a href="pay_penalty.php?id=<?= e(urlencode($loan['penalty_id'])) ?>"
                                       class="btn btn-success btn-sm">Pay</a>
                                <?php endif; ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <p>
            You have not borrowed any books yet.
            <a href="loan_book.php">Borrow a book</a>.
        </p>

    <?php endif; ?>

</section>

<?php require_once 'includes/footer.php'; ?>
