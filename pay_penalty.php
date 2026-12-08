<?php

require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/icons.php';
require_once 'includes/stripe.php';

requireLogin();

/*
|--------------------------------------------------------------------------
| Pay Penalty with Card
|--------------------------------------------------------------------------
| pay_penalty.php?id=P0001
|
| 1. The user types the card details on THIS page.
| 2. PHP looks the card up in the payment_card table (DATABASE) and checks
|    holder name, expiry date, CVV and status (Active / Blocked).
| 3. All OK: PHP creates a Stripe Checkout page (sandbox / test mode) and
|    REDIRECTS the user there. The user enters the same card number on
|    Stripe's page and Stripe approves or declines it.
| 4. Stripe sends the user back to payment_success.php, which asks Stripe
|    if it was really paid, marks the penalty Paid and opens the receipt.
|
| A card processing fee (config/app.php, RM 1.50) is added to every card
| payment, so even a small penalty is above Stripe's RM 2.00 minimum.
|
| The amount always comes from the database, never from the form.
*/

$pageTitle = 'Pay Penalty';

// Card processing fee (config/app.php), added on top of the penalty.
$processingFee = round((float) appConfig('card_processing_fee', 1.50), 2);

$userId    = $_SESSION['user_id'];
$penaltyId = trim($_GET['id'] ?? $_POST['penalty_id'] ?? '');

if ($penaltyId === '') {
    setError('Invalid penalty record.');
    redirect('payment_history.php');
}


/*
|--------------------------------------------------------------------------
| Load the penalty (must belong to this user)
|--------------------------------------------------------------------------
*/

function loadPenalty(PDO $pdo, string $penaltyId, $userId, bool $lock = false)
{
    $stmt = $pdo->prepare("
        SELECT
            p.penalty_id,
            p.overdue_days,
            p.penalty_amount,
            p.penalty_status,
            p.stripe_session_id,
            r.return_status,
            b.book_id,
            b.title
        FROM Penalty p
        INNER JOIN `Return` r
            ON p.return_id = r.return_id
        INNER JOIN Loan l
            ON r.loan_id = l.loan_id
        INNER JOIN Book b
            ON l.book_id = b.book_id
        WHERE p.penalty_id = ?
        AND l.user_id = ?
        LIMIT 1
    " . ($lock ? ' FOR UPDATE' : ''));

    $stmt->execute([$penaltyId, $userId]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$penalty = loadPenalty($pdo, $penaltyId, $userId);

if (!$penalty) {
    setError('Penalty record not found.');
    redirect('payment_history.php');
}

if ($penalty['penalty_status'] === 'Paid') {
    setSuccess('This penalty has already been paid.');
    redirect('receipt.php?id=' . urlencode($penalty['penalty_id']));
}

// Came back from Stripe with "Back" / cancel.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && ($_GET['payment'] ?? '') === 'cancelled') {
    setError('Payment cancelled. You have not been charged.');
}


/*
|--------------------------------------------------------------------------
| Process the payment
|--------------------------------------------------------------------------
*/

// Keep what the user typed (except the CVV) if the payment fails.
$old = [
    'card_holder' => '',
    'card_number' => '',
    'expiry'      => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $cardHolder = strtoupper(trim(preg_replace('/\s+/', ' ', $_POST['card_holder'] ?? '')));
    $cardNumber = preg_replace('/\D/', '', $_POST['card_number'] ?? '');
    $expiry     = trim($_POST['expiry'] ?? '');
    $cvv        = trim($_POST['cvv'] ?? '');

    $old = [
        'card_holder' => $cardHolder,
        'card_number' => trim(chunk_split($cardNumber, 4, ' ')),
        'expiry'      => $expiry,
    ];

    try {

        /*
        |------------------------------------------------------------------
        | 1. Check the format of what was typed
        |------------------------------------------------------------------
        */

        if ($cardHolder === '') {
            throw new Exception('Please enter the name on the card.');
        }

        if (!preg_match('/^\d{16}$/', $cardNumber)) {
            throw new Exception('Card number must be 16 digits.');
        }

        if (!preg_match('/^(0[1-9]|1[0-2])\s*\/\s*(\d{2})$/', $expiry, $m)) {
            throw new Exception('Expiry date must be in MM/YY format, e.g. 12/29.');
        }

        $expiryMonth = (int) $m[1];
        $expiryYear  = 2000 + (int) $m[2];

        if (!preg_match('/^\d{3,4}$/', $cvv)) {
            throw new Exception('CVV must be 3 or 4 digits.');
        }


        $pdo->beginTransaction();

        /*
        |------------------------------------------------------------------
        | 2. Reload the penalty and lock it (no double payment)
        |------------------------------------------------------------------
        */

        $penalty = loadPenalty($pdo, $penaltyId, $userId, true);

        if (!$penalty) {
            throw new Exception('Penalty record not found.');
        }

        if ($penalty['penalty_status'] === 'Paid') {
            throw new Exception('This penalty has already been paid.');
        }

        $amount = (float) $penalty['penalty_amount'];
        $total  = $amount + $processingFee;


        /*
        |------------------------------------------------------------------
        | 3. Find the card in the database and check every detail
        |------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT *
            FROM payment_card
            WHERE card_number = ?
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([$cardNumber]);

        $card = $stmt->fetch(PDO::FETCH_ASSOC);

        // One message for every mismatch, so nobody can guess card data.
        if (
            !$card
            || strtoupper(trim($card['card_holder'])) !== $cardHolder
            || (int) $card['expiry_month'] !== $expiryMonth
            || (int) $card['expiry_year'] !== $expiryYear
            || !hash_equals((string) $card['cvv'], $cvv)
        ) {
            throw new Exception('Payment declined: the card details are incorrect.');
        }

        if ($card['card_status'] !== 'Active') {
            throw new Exception('Payment declined: this card is blocked.');
        }

        // A card is valid until the last day of its expiry month.
        $lastValidDay = sprintf('%04d-%02d-01', $expiryYear, $expiryMonth);

        if (date('Y-m') > substr($lastValidDay, 0, 7)) {
            throw new Exception('Payment declined: this card has expired.');
        }

        /*
        |------------------------------------------------------------------
        | 4. Create the Stripe Checkout page (sandbox)
        |------------------------------------------------------------------
        */

        $stripe = stripeConfig();

        $amountInSen = toStripeAmount($amount);
        $feeInSen    = toStripeAmount($processingFee);
        $minInSen    = toStripeAmount($stripe['min_amount'] ?? 2.00);

        if ($amountInSen + $feeInSen < $minInSen) {
            throw new Exception(
                'Card payment needs at least ' . formatCurrency($stripe['min_amount'] ?? 2.00)
                . ' in total. Please pay this penalty at the library counter.'
            );
        }

        // Only Stripe sandbox card numbers work in test mode.
        if (stripeTestPaymentMethod($cardNumber) === null) {
            throw new Exception('Payment declined: this card cannot be used in test mode.');
        }

        // Close an earlier Stripe page for this penalty that is still open,
        // so the same penalty cannot be paid twice.
        if (!empty($penalty['stripe_session_id'])) {
            try {
                $oldSession = \Stripe\Checkout\Session::retrieve($penalty['stripe_session_id']);

                if ($oldSession->status === 'open') {
                    $oldSession->expire();
                } elseif ($oldSession->payment_status === 'paid') {
                    // Paid before but not recorded (e.g. browser closed).
                    $pdo->commit();
                    redirect('payment_success.php?session_id=' . urlencode($oldSession->id));
                }
            } catch (\Stripe\Exception\ApiErrorException $ignored) {
                // Old page not found (e.g. made with another key). Ignore it.
            }
        }

        $baseUrl = appBaseUrl();

        $metadata = [
            'penalty_id'     => $penalty['penalty_id'],
            'user_id'        => (string) $userId,
            'card_id'        => $card['card_id'],
            'processing_fee' => number_format($processingFee, 2, '.', ''),
        ];

        $lineItems = [[
            'quantity'   => 1,
            'price_data' => [
                'currency'     => $stripe['currency'] ?? 'myr',
                'unit_amount'  => $amountInSen,
                'product_data' => [
                    'name'        => 'Library Penalty ' . $penalty['penalty_id'],
                    'description' => 'Book: ' . $penalty['title'],
                ],
            ],
        ]];

        if ($feeInSen > 0) {
            $lineItems[] = [
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => $stripe['currency'] ?? 'myr',
                    'unit_amount'  => $feeInSen,
                    'product_data' => [
                        'name' => 'Card processing fee',
                    ],
                ],
            ];
        }

        $sessionParams = [
            'mode'       => 'payment',
            'line_items' => $lineItems,
            'metadata'            => $metadata,
            'payment_intent_data' => [
                'description' => 'Library penalty ' . $penalty['penalty_id'] . ' - ' . $penalty['title'],
                'metadata'    => $metadata,
            ],
            'success_url' => $baseUrl . '/payment_success.php?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'  => $baseUrl . '/pay_penalty.php?id=' . urlencode($penalty['penalty_id']) . '&payment=cancelled',
        ];

        $email = currentUser()['email'] ?? '';
        if ($email !== '') {
            $sessionParams['customer_email'] = $email;
        }

        $session = \Stripe\Checkout\Session::create($sessionParams);

        // Remember which Stripe page belongs to this penalty.
        $stmt = $pdo->prepare("
            UPDATE Penalty
            SET stripe_session_id = ?
            WHERE penalty_id = ?
            AND penalty_status = 'Unpaid'
        ");

        $stmt->execute([$session->id, $penalty['penalty_id']]);

        $pdo->commit();


        /*
        |------------------------------------------------------------------
        | 5. Send the user to Stripe's payment page
        |------------------------------------------------------------------
        */

        header('Location: ' . $session->url, true, 303);
        exit;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Card payment error: ' . $e->getMessage());

        if ($e instanceof PDOException) {
            setError('Database error. The payment was not processed.');
        } elseif ($e instanceof \Stripe\Exception\ApiErrorException) {
            setError('Payment service error: ' . $e->getMessage());
        } else {
            setError($e->getMessage());
        }

        // Fall through and show the form again with the error.
    }
}


require_once 'includes/header.php';

?>

<div class="page-header">
    <h1>Pay Penalty</h1>
    <p>Pay your library penalty securely with a card.</p>
</div>

<?php showMessage(); ?>

<div class="pay-layout">

    <!-- Order summary -->
    <section class="content-section pay-summary">

        <h2>Payment Summary</h2>

        <dl class="pay-summary-list">
            <div>
                <dt>Penalty ID</dt>
                <dd><?= e($penalty['penalty_id']) ?></dd>
            </div>
            <div>
                <dt>Book</dt>
                <dd><?= e($penalty['title']) ?> <small>(<?= e($penalty['book_id']) ?>)</small></dd>
            </div>
            <div>
                <dt>Reason</dt>
                <dd>
                    <?= e($penalty['return_status'] === 'Damaged' ? 'Damaged book' : 'Overdue return') ?>
                    <?php if ((int) $penalty['overdue_days'] > 0): ?>
                        <small>(<?= e($penalty['overdue_days']) ?> day(s) late)</small>
                    <?php endif; ?>
                </dd>
            </div>
        </dl>

        <dl class="pay-summary-list">
            <div>
                <dt>Penalty</dt>
                <dd><?= e(formatCurrency($penalty['penalty_amount'])) ?></dd>
            </div>
            <div>
                <dt>Card processing fee</dt>
                <dd><?= e(formatCurrency($processingFee)) ?></dd>
            </div>
        </dl>

        <div class="pay-total">
            <span>Total to pay</span>
            <strong><?= e(formatCurrency($penalty['penalty_amount'] + $processingFee)) ?></strong>
        </div>

        <p class="pay-fee-note">
            <small>No processing fee if you pay at the library counter.</small>
        </p>

    </section>

    <!-- Card form -->
    <section class="content-section pay-form">

        <h2><?= icon('card') ?> Card Details</h2>

        <!-- Live card preview -->
        <div class="card-preview" aria-hidden="true">
            <span class="card-chip"></span>
            <span class="card-preview-number" data-card-preview="number">•••• •••• •••• ••••</span>
            <div class="card-preview-bottom">
                <span>
                    <small>Card Holder</small>
                    <b data-card-preview="holder">YOUR NAME</b>
                </span>
                <span>
                    <small>Expires</small>
                    <b data-card-preview="expiry">MM/YY</b>
                </span>
            </div>
        </div>

        <form method="POST"
              action="pay_penalty.php?id=<?= e(urlencode($penalty['penalty_id'])) ?>"
              data-confirm="Your card details will be checked, then you will go to Stripe's secure page to pay <?= e(formatCurrency($penalty['penalty_amount'] + $processingFee)) ?> (incl. <?= e(formatCurrency($processingFee)) ?> processing fee). Continue?"
              data-confirm-title="Continue to Payment"
              data-confirm-ok="Continue"
              autocomplete="off">

            <?= csrfField() ?>

            <input type="hidden" name="penalty_id" value="<?= e($penalty['penalty_id']) ?>">

            <div class="form-group">
                <label for="card_holder">Name on Card</label>
                <input type="text"
                       id="card_holder"
                       name="card_holder"
                       maxlength="100"
                       placeholder="e.g. ALI BIN AHMAD"
                       value="<?= e($old['card_holder']) ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="card_number">Card Number</label>
                <input type="text"
                       id="card_number"
                       name="card_number"
                       inputmode="numeric"
                       maxlength="19"
                       placeholder="1234 5678 9012 3456"
                       value="<?= e($old['card_number']) ?>"
                       required>
            </div>

            <div class="pay-row">
                <div class="form-group">
                    <label for="expiry">Expiry Date</label>
                    <input type="text"
                           id="expiry"
                           name="expiry"
                           inputmode="numeric"
                           maxlength="5"
                           placeholder="MM/YY"
                           value="<?= e($old['expiry']) ?>"
                           required>
                </div>

                <div class="form-group">
                    <label for="cvv">CVV</label>
                    <input type="password"
                           id="cvv"
                           name="cvv"
                           inputmode="numeric"
                           maxlength="4"
                           placeholder="123"
                           required>
                </div>
            </div>

            <div class="info-note">
                <?= icon('card') ?>
                <span>
                    After the check you will go to <strong>Stripe's secure payment page</strong>.
                    Enter the <strong>same card number</strong> there to finish paying.
                </span>
            </div>

            <div class="pay-actions">
                <button type="submit" class="btn btn-success">
                    <?= icon('card') ?> Continue to Pay <?= e(formatCurrency($penalty['penalty_amount'] + $processingFee)) ?>
                </button>

                <a href="payment_history.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>

        </form>

    </section>

</div>

<script>
// Card form helpers: format as you type and update the card preview.
(function () {
    const number = document.getElementById('card_number');
    const expiry = document.getElementById('expiry');
    const holder = document.getElementById('card_holder');
    const cvv    = document.getElementById('cvv');
    const show   = (key, text) => {
        const el = document.querySelector('[data-card-preview="' + key + '"]');
        if (el) el.textContent = text;
    };

    function updateNumber() {
        const digits = number.value.replace(/\D/g, '').slice(0, 16);
        number.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
        show('number', (digits + '•'.repeat(16 - digits.length)).replace(/(.{4})(?=.)/g, '$1 '));
    }

    function updateExpiry(e) {
        let digits = expiry.value.replace(/\D/g, '').slice(0, 4);
        // Don't re-add the slash while the user is deleting it.
        const deleting = e && e.inputType && e.inputType.startsWith('delete');
        if (digits.length >= 3 || (digits.length === 2 && !deleting)) {
            digits = digits.slice(0, 2) + '/' + digits.slice(2);
        }
        expiry.value = digits;
        show('expiry', digits || 'MM/YY');
    }

    function updateHolder() {
        show('holder', holder.value.trim().toUpperCase() || 'YOUR NAME');
    }

    number.addEventListener('input', updateNumber);
    expiry.addEventListener('input', updateExpiry);
    holder.addEventListener('input', updateHolder);
    cvv.addEventListener('input', () => { cvv.value = cvv.value.replace(/\D/g, '').slice(0, 4); });

    updateNumber();
    updateExpiry();
    updateHolder();
})();
</script>

<?php require_once 'includes/footer.php'; ?>
