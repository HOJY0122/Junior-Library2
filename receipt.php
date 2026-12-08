<?php

require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/icons.php';

requireLogin();

/*
|--------------------------------------------------------------------------
| Payment Receipt
|--------------------------------------------------------------------------
| receipt.php?id=P0001
|
| Shown automatically after a successful card payment (pay_penalty.php), and can be opened
| again any time from Payment History ("Receipt" button) to view or print.
|
| Who can see it: the user who owns the penalty, or an Admin.
| Only PAID penalties have a receipt.
*/

$pageTitle = 'Payment Receipt';

$userId    = $_SESSION['user_id'];
$isAdmin   = ($_SESSION['role'] ?? '') === 'Admin';
$penaltyId = trim($_GET['id'] ?? '');

if ($penaltyId === '') {
    setError('Receipt not found.');
    redirect('payment_history.php');
}

/*
|--------------------------------------------------------------------------
| Load the payment
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        p.penalty_id,
        p.overdue_days,
        p.penalty_amount,
        p.processing_fee,
        p.penalty_status,
        p.payment_date,
        p.payment_method,
        p.stripe_payment_intent,
        p.stripe_receipt_url,
        c.card_number,
        c.card_holder,
        c.card_brand,
        c.expiry_month,
        c.expiry_year,
        r.return_id,
        r.return_date,
        r.return_status,
        l.loan_id,
        l.loan_date,
        l.due_date,
        l.user_id,
        b.book_id,
        b.title,
        b.author,
        u.full_name,
        u.email
    FROM Penalty p
    INNER JOIN `Return` r
        ON p.return_id = r.return_id
    INNER JOIN Loan l
        ON r.loan_id = l.loan_id
    INNER JOIN Book b
        ON l.book_id = b.book_id
    INNER JOIN `User` u
        ON l.user_id = u.user_id
    LEFT JOIN payment_card c
        ON p.card_id = c.card_id
    WHERE p.penalty_id = ?
    LIMIT 1
");
$stmt->execute([$penaltyId]);
$receipt = $stmt->fetch();

// Same message for "not found" and "not yours", so IDs cannot be guessed.
if (!$receipt || (!$isAdmin && (string) $receipt['user_id'] !== (string) $userId)) {
    setError('Receipt not found.');
    redirect('payment_history.php');
}

if ($receipt['penalty_status'] !== 'Paid') {
    setError('This penalty has not been paid yet, so there is no receipt.');
    redirect('payment_history.php');
}

/*
|--------------------------------------------------------------------------
| Prepare display values
|--------------------------------------------------------------------------
*/

$receiptNo = 'RCPT-' . $receipt['penalty_id'];

$paidByCard    = ($receipt['payment_method'] ?? '') === 'Card';
$paymentMethod = $paidByCard ? 'Card' : 'Counter / Manual';

// Only the last 4 digits of the card are ever shown.
$hasCardInfo = $paidByCard && !empty($receipt['card_number']);

if ($hasCardInfo) {
    $paymentMethod = 'Card •••• ' . substr($receipt['card_number'], -4);

    // For the "Show Card" panel: first 4 + last 4 digits only, never the CVV.
    $maskedNumber = substr($receipt['card_number'], 0, 4) . ' •••• •••• ' . substr($receipt['card_number'], -4);
    $cardExpiry   = sprintf('%02d/%02d', $receipt['expiry_month'], $receipt['expiry_year'] % 100);
}

$overdueDays   = (int) $receipt['overdue_days'];
$penaltyAmount = (float) $receipt['penalty_amount'];
$processingFee = (float) ($receipt['processing_fee'] ?? 0);
$totalAmount   = $penaltyAmount + $processingFee;
$penaltyPerDay = (float) appConfig('penalty_per_day', 1.00);

// Split the total into its parts so the receipt explains the charge.
$lineItems = [];

if ($receipt['return_status'] === 'Damaged') {
    $overdueCharge = $overdueDays * $penaltyPerDay;
    $damageCharge  = $penaltyAmount - $overdueCharge;

    $lineItems[] = [
        'Damaged book compensation',
        $receipt['title'] . ' (' . $receipt['book_id'] . ')',
        $damageCharge,
    ];

    if ($overdueCharge > 0) {
        $lineItems[] = [
            'Overdue penalty',
            $overdueDays . ' day(s) × ' . formatCurrency($penaltyPerDay),
            $overdueCharge,
        ];
    }
} else {
    $lineItems[] = [
        'Overdue penalty',
        $overdueDays . ' day(s) late: ' . $receipt['title'] . ' (' . $receipt['book_id'] . ')',
        $penaltyAmount,
    ];
}

if ($processingFee > 0) {
    $lineItems[] = [
        'Card processing fee',
        'Online card payment',
        $processingFee,
    ];
}

require_once 'includes/header.php';
?>

<?php showMessage(); ?>

<div class="receipt-actions no-print">

    <a href="payment_history.php" class="btn btn-secondary" title="Back to Payment History">
        <?= icon('arrow-left') ?> Back
    </a>

    <div class="btn-group">
        <?php if ($hasCardInfo): ?>
            <button type="button"
                    class="btn btn-outline"
                    data-toggle-card
                    aria-expanded="false"
                    aria-controls="receiptCard">
                <?= icon('card') ?> <span>Show Card</span>
            </button>
        <?php endif; ?>

        <?php if (!empty($receipt['stripe_receipt_url'])): ?>
            <a href="<?= e($receipt['stripe_receipt_url']) ?>"
               class="btn btn-outline"
               target="_blank"
               rel="noopener">
                <?= icon('receipt') ?> <span>Online Receipt</span>
            </a>
        <?php endif; ?>

        <button type="button" class="btn btn-primary" onclick="printReceipt();">
            <?= icon('printer') ?> Print / Save as PDF
        </button>
    </div>

</div>

<?php if ($hasCardInfo): ?>
    <!-- Card used for this payment (screen only, never printed) -->
    <section class="receipt-card no-print" id="receiptCard" hidden>

        <div class="card-preview">
            <span class="card-chip"></span>
            <span class="card-preview-number"><?= e($maskedNumber) ?></span>
            <div class="card-preview-bottom">
                <span>
                    <small>Card Holder</small>
                    <b><?= e($receipt['card_holder']) ?></b>
                </span>
                <span>
                    <small>Expires</small>
                    <b><?= e($cardExpiry) ?></b>
                </span>
            </div>
            <span class="card-preview-brand"><?= e($receipt['card_brand']) ?></span>
        </div>

        <dl class="detail-grid">
            <dt>Card</dt>
            <dd><?= e($receipt['card_brand']) ?> ending <?= e(substr($receipt['card_number'], -4)) ?></dd>

            <dt>Card Holder</dt>
            <dd><?= e($receipt['card_holder']) ?></dd>

            <dt>Expiry</dt>
            <dd><?= e($cardExpiry) ?></dd>

            <dt>Amount Charged</dt>
            <dd><?= e(formatCurrency($totalAmount)) ?></dd>

            <?php if (!empty($receipt['stripe_payment_intent'])): ?>
                <dt>Transaction ID</dt>
                <dd><code><?= e($receipt['stripe_payment_intent']) ?></code></dd>
            <?php endif; ?>
        </dl>

    </section>

    <script>
    // Show / hide the card panel.
    document.addEventListener('DOMContentLoaded', function () {
        const button = document.querySelector('[data-toggle-card]');
        const panel  = document.getElementById('receiptCard');

        button.addEventListener('click', function () {
            const open = panel.hidden;
            panel.hidden = !open;
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            button.querySelector('span').textContent = open ? 'Hide Card' : 'Show Card';
        });
    });
    </script>
<?php endif; ?>

<article class="receipt">

    <header class="receipt-head">

        <div class="receipt-brand">
            <img src="assets/img/logo.svg" alt="">
            <div>
                <strong>Library Management System</strong>
                <small>Official Payment Receipt</small>
            </div>
        </div>

        <div class="receipt-title">
            <h1>RECEIPT</h1>
            <span><?= e($receiptNo) ?></span>
        </div>

    </header>

    <div class="receipt-body">

        <div class="receipt-paid">
            <span class="check"><?= icon('check') ?></span>
            <div>
                <strong>Payment received</strong>
                <span>Paid on <?= e(formatDate($receipt['payment_date'])) ?> by <?= e($paymentMethod) ?></span>
            </div>
            <span class="amount"><?= e(formatCurrency($totalAmount)) ?></span>
        </div>

        <div class="receipt-grid">

            <div>
                <h4>Billed To</h4>
                <p><strong><?= e($receipt['full_name']) ?></strong></p>
                <p>User ID: <?= e($receipt['user_id']) ?></p>
                <p><?= e($receipt['email']) ?></p>
            </div>

            <div>
                <h4>Receipt Details</h4>
                <p>Receipt No: <strong><?= e($receiptNo) ?></strong></p>
                <p>Payment Date: <?= e(formatDate($receipt['payment_date'])) ?></p>
                <p>Method: <?= e($paymentMethod) ?></p>
            </div>

            <div>
                <h4>Loan</h4>
                <p>Loan ID: <?= e($receipt['loan_id']) ?></p>
                <p>Borrowed: <?= e(formatDate($receipt['loan_date'])) ?></p>
                <p>Due: <?= e(formatDate($receipt['due_date'])) ?></p>
            </div>

            <div>
                <h4>Return</h4>
                <p>Return ID: <?= e($receipt['return_id']) ?></p>
                <p>Returned: <?= e(formatDate($receipt['return_date'])) ?></p>
                <p>Status: <?= e($receipt['return_status']) ?></p>
            </div>

        </div>

        <table class="receipt-items">
            <thead>
                <tr>
                    <th>Description</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lineItems as [$label, $detail, $amount]): ?>
                    <tr>
                        <td>
                            <strong><?= e($label) ?></strong><br>
                            <small><?= e($detail) ?></small>
                        </td>
                        <td><?= e(formatCurrency($amount)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td>Total Paid</td>
                    <td><?= e(formatCurrency($totalAmount)) ?></td>
                </tr>
            </tfoot>
        </table>

    </div>

    <footer class="receipt-foot">
        <p>Penalty ID: <?= e($receipt['penalty_id']) ?></p>
        <p>Thank you. This is a computer-generated receipt and does not require a signature.</p>
    </footer>

</article>

<?php require_once 'includes/footer.php'; ?>
