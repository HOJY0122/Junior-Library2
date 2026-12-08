<?php

require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/stripe.php';

requireLogin();

/*
|--------------------------------------------------------------------------
| Back from Stripe
|--------------------------------------------------------------------------
| Stripe sends the user here after paying:
|   payment_success.php?session_id=cs_test_...
|
| Never trust this URL alone: anyone can type it. We ask Stripe's server
| whether the payment really went through, and only then mark it Paid.
*/

$userId    = $_SESSION['user_id'];
$sessionId = trim($_GET['session_id'] ?? '');

if ($sessionId === '') {
    setError('Missing payment session.');
    redirect('payment_history.php');
}

try {

    stripeConfig();

    /*
    |----------------------------------------------------------------------
    | 1. Ask Stripe for the real result (with the card that was used)
    |----------------------------------------------------------------------
    */

    $session = \Stripe\Checkout\Session::retrieve([
        'id'     => $sessionId,
        'expand' => ['payment_intent.latest_charge'],
    ]);

    $penaltyId = (string) ($session->metadata->penalty_id ?? '');

    if ($penaltyId === '') {
        throw new Exception('Payment is not linked to any penalty.');
    }

    if ((string) ($session->metadata->user_id ?? '') !== (string) $userId) {
        throw new Exception('This payment belongs to another account.');
    }

    if ($session->payment_status !== 'paid') {
        setError('Payment was not completed. You have not been charged.');
        redirect('pay_penalty.php?id=' . urlencode($penaltyId));
    }

    $intent    = $session->payment_intent;
    $intentId  = is_object($intent) ? $intent->id : (string) $intent;
    $stripeCard = null;

    if (is_object($intent) && is_object($intent->latest_charge ?? null)) {
        $stripeCard = $intent->latest_charge->payment_method_details->card ?? null;
    }


    /*
    |----------------------------------------------------------------------
    | 2. Mark the penalty Paid (inside a transaction)
    |----------------------------------------------------------------------
    */

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT
            penalty_id,
            penalty_amount,
            penalty_status
        FROM Penalty
        WHERE penalty_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$penaltyId]);

    $penalty = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$penalty) {
        throw new Exception('Penalty record not found.');
    }

    if ($penalty['penalty_status'] === 'Paid') {
        // Page refreshed, or already recorded. Nothing more to do.
        $pdo->commit();
        redirect('receipt.php?id=' . urlencode($penaltyId));
    }

    // Amount paid on Stripe = penalty (from our database) + processing fee.
    $processingFee = round((float) ($session->metadata->processing_fee ?? 0), 2);

    if ((int) $session->amount_total !== toStripeAmount($penalty['penalty_amount']) + toStripeAmount($processingFee)) {
        throw new Exception('Paid amount does not match the penalty. Please contact the library.');
    }


    /*
    |----------------------------------------------------------------------
    | 3. Which of our cards was used?
    |----------------------------------------------------------------------
    | The card checked on our page is in the metadata. Keep it only if the
    | card actually used on Stripe has the same last 4 digits; otherwise
    | look for our card with those last 4 digits.
    */

    $cardId = null;
    $last4  = $stripeCard->last4 ?? null;

    $stmt = $pdo->prepare("SELECT card_id, card_number FROM payment_card WHERE card_id = ?");
    $stmt->execute([(string) ($session->metadata->card_id ?? '')]);
    $checkedCard = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($checkedCard && ($last4 === null || substr($checkedCard['card_number'], -4) === $last4)) {
        $cardId = $checkedCard['card_id'];
    } elseif ($last4 !== null) {
        $stmt = $pdo->prepare("SELECT card_id FROM payment_card WHERE RIGHT(card_number, 4) = ?");
        $stmt->execute([$last4]);
        $matches = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $cardId  = count($matches) === 1 ? $matches[0] : null;
    }

    $stmt = $pdo->prepare("
        UPDATE Penalty
        SET penalty_status = 'Paid',
            payment_date = CURDATE(),
            payment_method = 'Card',
            processing_fee = ?,
            card_id = ?,
            stripe_session_id = ?,
            stripe_payment_intent = ?
        WHERE penalty_id = ?
        AND penalty_status = 'Unpaid'
    ");

    $stmt->execute([$processingFee, $cardId, $session->id, $intentId, $penaltyId]);

    $pdo->commit();

    $paidWith = $last4 !== null
        ? ' with ' . ucfirst((string) ($stripeCard->brand ?? 'card')) . ' card ending ' . $last4
        : '';

    setSuccess(
        'Payment successful. ' . formatCurrency($session->amount_total / 100)
        . ' paid for penalty ' . $penaltyId . $paidWith . '.'
    );

    redirect('receipt.php?id=' . urlencode($penaltyId));

} catch (\Stripe\Exception\ApiErrorException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Stripe check failed: ' . $e->getMessage());
    setError('Could not confirm the payment: ' . $e->getMessage());

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Payment success error: ' . $e->getMessage());
    setError($e instanceof PDOException
        ? 'Database error while saving the payment. Please contact the library.'
        : $e->getMessage());
}

redirect('payment_history.php');
