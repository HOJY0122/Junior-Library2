<?php

/*
|--------------------------------------------------------------------------
| Library Rules
|--------------------------------------------------------------------------
| Change the library's rules here. Every page reads them from this file,
| so you never need to search the code for hardcoded numbers.
| Load them with: appConfig('penalty_per_day')
*/

return [
    // Overdue penalty in RM, charged for each day a book is late.
    'penalty_per_day' => 1.00,

    // Optional fee in RM added to every CARD payment (not counter).
    // 0.00 = no fee. The pay page and receipt only show it when > 0.
    'card_processing_fee' => 0.00,

    // How many days each role can borrow a book for.
    'loan_days' => [
        'Student' => 5,
        'Staff'   => 7,
        'Admin'   => 7,
    ],
];
