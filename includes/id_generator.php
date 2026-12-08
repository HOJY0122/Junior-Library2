<?php

/*
|--------------------------------------------------------------------------
| Shared ID Generator
|--------------------------------------------------------------------------
| Creates the next ID in order: L0001, L0002, ... L9999, L10000 ...
*/

if (!function_exists('generateNextId')) {
    /**
     * @param PDO    $pdo
     * @param string $table  Table name, e.g. 'Loan'
     * @param string $column ID column, e.g. 'loan_id'
     * @param string $prefix Letter(s) in front, e.g. 'L'
     * @param int    $digits Minimum number of digits (zero-padded)
     */
    function generateNextId(
        PDO $pdo,
        string $table,
        string $column,
        string $prefix,
        int $digits = 4
    ): string {
        foreach ([$table, $column, $prefix] as $name) {
            if (!preg_match('/^[A-Za-z_]+$/', $name)) {
                throw new InvalidArgumentException('Invalid ID generator setting.');
            }
        }

        $prefixLength = strlen($prefix);

        $stmt = $pdo->prepare("
            SELECT MAX(CAST(SUBSTRING($column, ?) AS UNSIGNED))
            FROM `$table`
            WHERE $column REGEXP ?
        ");
        $stmt->execute([
            $prefixLength + 1,
            '^' . $prefix . '[0-9]+$',
        ]);

        $nextNumber = ((int) $stmt->fetchColumn()) + 1;

        return $prefix . str_pad((string) $nextNumber, $digits, '0', STR_PAD_LEFT);
    }
}

/*
|--------------------------------------------------------------------------
| One function per ID type, so pages don't repeat table/column names.
|--------------------------------------------------------------------------
*/

if (!function_exists('generateLoanId')) {
    function generateLoanId(PDO $pdo): string
    {
        return generateNextId($pdo, 'Loan', 'loan_id', 'L');
    }
}

if (!function_exists('generateReturnId')) {
    function generateReturnId(PDO $pdo): string
    {
        return generateNextId($pdo, 'Return', 'return_id', 'R');
    }
}

if (!function_exists('generatePenaltyId')) {
    function generatePenaltyId(PDO $pdo): string
    {
        return generateNextId($pdo, 'Penalty', 'penalty_id', 'P');
    }
}

if (!function_exists('generateFavouriteId')) {
    function generateFavouriteId(PDO $pdo): string
    {
        return generateNextId($pdo, 'Favourite_List', 'favourite_id', 'F');
    }
}

if (!function_exists('generateFacilityId')) {
    function generateFacilityId(PDO $pdo): string
    {
        return generateNextId($pdo, 'Facility', 'facility_id', 'FY', 5);
    }
}

if (!function_exists('generateBookingId')) {
    function generateBookingId(PDO $pdo): string
    {
        return generateNextId($pdo, 'Booking', 'booking_id', 'BG', 5);
    }
}

if (!function_exists('generateIssueId')) {
    function generateIssueId(PDO $pdo): string
    {
        return generateNextId($pdo, 'Facility_Issue', 'issue_id', 'IS', 5);
    }
}

if (!function_exists('generateReplyId')) {
    function generateReplyId(PDO $pdo): string
    {
        return generateNextId($pdo, 'Reply_Facility_Issue', 'reply_id', 'RF', 5);
    }
}
