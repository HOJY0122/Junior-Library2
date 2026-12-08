<?php

/*
|--------------------------------------------------------------------------
| Stripe Helper
|--------------------------------------------------------------------------
| Loads the Stripe library and settings in one place.
|
| How a card payment works (pay_penalty.php):
|   1. The user types the card on OUR page.
|   2. We check the card against the payment_card table (database).
|   3. We redirect the user to Stripe Checkout (sandbox / test mode) to pay.
|   4. payment_success.php checks the result with Stripe.
|
| Only Stripe sandbox card numbers can be paid in test mode, so the dummy
| cards use them (see stripeTestPaymentMethod() below).
*/

require_once __DIR__ . '/../vendor/autoload.php';

if (!function_exists('stripeConfig')) {
    /**
     * Load config/stripe.php and set the API key.
     * Throws an Exception with a clear message if it is not set up yet.
     */
    function stripeConfig(): array
    {
        $configFile = __DIR__ . '/../config/stripe.php';

        if (!file_exists($configFile)) {
            throw new Exception(
                'Card payment is not set up. Copy config/stripe.example.php to '
                . 'config/stripe.php and add your Stripe test secret key.'
            );
        }

        $config = require $configFile;
        $key    = (string) ($config['secret_key'] ?? '');

        if (!preg_match('/^sk_(test|live)_/', $key)) {
            throw new Exception(
                'Stripe secret key is missing. Add your sk_test_... key in config/stripe.php.'
            );
        }

        \Stripe\Stripe::setApiKey($key);

        return $config;
    }
}

if (!function_exists('toStripeAmount')) {
    /**
     * Convert ringgit to sen. Stripe uses the smallest currency unit.
     * RM 5.50 -> 550
     */
    function toStripeAmount($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}

if (!function_exists('stripeTestPaymentMethod')) {
    /**
     * Stripe sandbox card number -> Stripe's ready-made test card.
     * Returns null if Stripe has no test card for this number.
     * List: https://docs.stripe.com/testing
     */
    function stripeTestPaymentMethod(string $cardNumber): ?string
    {
        $testCards = [
            '4242424242424242' => 'pm_card_visa',                                // success
            '5555555555554444' => 'pm_card_mastercard',                          // success
            '4000000000000002' => 'pm_card_chargeDeclined',                      // declined
            '4000000000009995' => 'pm_card_chargeDeclinedInsufficientFunds',     // insufficient funds
            '4000000000000069' => 'pm_card_chargeDeclinedExpiredCard',          // expired card
            '4000000000000127' => 'pm_card_chargeDeclinedIncorrectCvc',          // incorrect CVC
            '4000000000000119' => 'pm_card_chargeDeclinedProcessingError',       // processing error
        ];

        return $testCards[$cardNumber] ?? null;
    }
}

if (!function_exists('cardBrand')) {
    /**
     * Card brand from the first digit(s) of the number.
     */
    function cardBrand(string $cardNumber): string
    {
        if (str_starts_with($cardNumber, '4')) {
            return 'Visa';
        }

        if (preg_match('/^(5[1-5]|2[2-7])/', $cardNumber)) {
            return 'Mastercard';
        }

        if (preg_match('/^3[47]/', $cardNumber)) {
            return 'American Express';
        }

        return 'Card';
    }
}

if (!function_exists('appBaseUrl')) {
    /**
     * Full URL of this app's folder, e.g. http://localhost/library
     * (used for Stripe's success / cancel links).
     */
    function appBaseUrl(): string
    {
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $scheme  = $isHttps ? 'https' : 'http';
        $host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $folder  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');

        return $scheme . '://' . $host . $folder;
    }
}
