<?php

/*
|--------------------------------------------------------------------------
| Stripe Settings
|--------------------------------------------------------------------------
| 1. Copy this file and rename the copy to: config/stripe.php
| 2. Paste your Stripe TEST secret key below.
|    Stripe Dashboard -> Developers -> API keys -> Secret key (sk_test_...)
|
| config/stripe.php is listed in .gitignore so your key is never committed.
*/

return [
    'secret_key' => 'YOUR_STRIPE_SECRET_KEY',

    // Malaysian Ringgit. Stripe amounts are in sen (RM 1.00 = 100).
    'currency'   => 'myr',

    // Stripe will not charge less than RM 2.00 in MYR. Smaller penalties
    // are paid by card without going to Stripe (database check only).
    'min_amount' => 2.00,
];
