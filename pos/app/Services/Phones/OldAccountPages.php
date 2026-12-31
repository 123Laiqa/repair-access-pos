<?php

namespace App\Services\Phones;

/**
 * The pages under "Accounts" in the words and the order of a phone trader's old POS.
 * Same switch as OldWords (RA_PHONE_MATCH_SHOPS, off by default): with it off, every word and place on these pages is ours, as before.
 *
 * Every old word here was read from the old screens (the owner's list "exact words and order", 31 Dec 2026, pages C4 and C8 to C24),
 * spelling and capitals as they are there. Nothing is made up: what the list doesn't name keeps our word, and what only we have stays,
 * after the old ones. Only words and order change. What is posted to the server and every check before a save stay exactly as they were.
 */
final class OldAccountPages
{
    /** Page => [our word => the old word]. */
    private const WORDS = [
        // C8 "Create", and the same boxes under Details on an account's own page
        'new' => ['New account' => 'Create New Account', 'All accounts' => 'View existing', 'Add account' => 'Create!'],
        'fields' => ['Name' => 'Company', 'Contact' => 'Contact Name', 'Company number' => 'Company Number', 'VAT number' => 'Vat Number', 'Phone' => 'Phone', 'Mobile' => 'Mobile', 'Address line 1' => 'Address1', 'Address line 2' => 'Address2',
            'City' => 'City', 'Postcode' => 'Postcode', 'Country' => 'Country', 'Email' => 'Email', 'Type' => 'Account Type*', 'Should buy again within (days)' => 'Should Visit Again', 'Usual currency' => 'Currency*'],
        // C9 "View"
        'list' => ['Accounts' => 'Accounts List', 'New account' => 'New Account'],
        // C10 "Import"
        'import' => ['Import accounts' => 'Import Accounts', 'Download the example' => 'Download sample', 'Check the file' => 'Preview', 'Balances are from' => 'Balances dated', 'Row' => 'Row', 'Name' => 'Company', 'Contact' => 'Contact Name', 'Type' => 'Type',
            'Check' => 'Status', 'Add' => 'Import accounts'],
        // C4 and C12 "Receive Payment", C13 "Make Payment", C14 "Create JV": the title of each, then the words they share
        'pay-title' => ['Receive a payment' => 'Receive Payment', 'Make a payment' => 'Make a Payment', 'Journal' => 'Journal Voucher'],
        'pay' => ['All accounts' => 'View existing', 'Receive a payment' => 'Receive Payment', 'Make a payment' => 'Make Payment', 'Journal' => 'Journal Voucher', 'Common entries' => 'How to record common entries', 'Date' => 'Date', 'Account' => 'Account',
            'Search by name' => 'Select Account', 'Note (printed on the receipt)' => 'Note', 'Note' => 'Note', 'Amount' => 'Amount', 'Bank account' => 'Bank Account', 'Save payment' => 'Create!', 'Save journal' => 'Create!'],
        // C15 "Dashboard" (of the accounts)
        'dashboard' => ['Money in and out' => 'Accounts Dashboard', 'Show' => 'Show', 'Type' => 'Account type', 'Month' => 'Month', 'Total' => 'Total'],
        // C17 "Monthly Expenses"
        'monthly' => ['Monthly costs' => 'Monthly Expenses'],
        // C18 "Customers to chase"
        'visits' => ['Customers to visit' => 'Customers past their visit again activity date', 'Name' => 'Company', 'Contact' => 'Contact Name', 'Company number' => 'Company Number', 'Buys within' => 'Visit Again Days', 'Last bought' => 'Last Activity',
            'Mobile' => 'Mobile', 'Phone' => 'Phone', 'City' => 'City', 'They owe' => 'Account-Balance'],
        // C19 "End of day"
        'day' => ['End of day' => 'End of day', 'Day' => 'Day', 'Print the day' => 'Print the day', 'Print on till roll' => 'Print on the till roll', 'What the shop took' => '1 - What the shop took today', 'Count the drawer' => '2 - Count the drawer', 'Cash up' => '3 - Cash up',
            'Total in the drawer' => 'Counted in the drawer', 'Envelope' => 'Into the envelope', 'Float left' => 'Float left in the drawer', 'Note' => 'Note', 'Who worked' => '4 - Who worked today', 'Name' => 'Who', 'Started' => 'Started', 'Finished' => 'Finished',
            'On the clock' => 'On the clock', 'Break' => 'Break', 'Hours' => 'Hours worked', 'Add somebody' => 'Add somebody', 'New staff member' => 'New staff member', 'Save and close the till' => 'Save the cash-up', 'Save the count' => 'Save the cash-up'],
        // C20 "Ledger"
        'ledger' => ['Ledger' => 'Account Ledger', 'Account' => 'Account', 'Show' => 'View Ledger'],
        // C23 "Profit & Loss"
        'profit' => ['Profit and loss' => 'Profit & Loss Report', 'Show' => 'Show Profit & Loss'],
        // C24 "Trial Balance"
        'trial' => ['Trial balance' => 'Trial Balance', 'Show' => 'Generate Trial Balance'],
        // Choices: the value that is posted => the old word, in the old order
        'kinds' => ['other' => 'Other', 'income' => 'Income', 'expense' => 'Expense', 'bank' => 'Bank', 'capital' => 'Capital / Equity', 'customer' => 'Customer', 'supplier' => 'Supplier', 'liability' => 'Liability', 'staff' => 'Staff'],
        'methods' => ['cash' => 'Cash', 'bank' => 'Bank'],
        'by' => ['month' => 'Monthly', 'week' => 'Weekly', 'year' => 'Yearly'],
    ];

    /** Old words for a thing that has no words of ours on the page: small texts, headings over a group of boxes, the name a button shows when the pointer is on it, a link to another page of ours. */
    /**
     * "Should Visit Again" on an account: the old list, in its order, with the days each one saves. The first is chosen on a new account
     * (owner, 31 Dec 2026). "1 Month" saves 30: the old page's own value for it was 56, taken to be its mistake.
     */
    public const VISIT = [7 => '1 Week', 14 => '2 Weeks', 21 => '3 Weeks', 28 => '4 Weeks', 30 => '1 Month'];

    public const MORE = [
        'import' => ['list' => 'View existing', 'head' => 'Import existing accounts', 'in' => 'Owes us', 'out' => 'We owe'],
        'pay' => ['date' => "Leave empty for today's date.", 'account' => 'Create a new account', 'ledger' => 'Ledger'],
        'dashboard' => ['monthly' => 'Monthly expenses', 'period' => 'Period', 'text' => 'Everything below is what happened this period, not a balance as of its last day.',
            'this' => 'This month', 'last' => 'Last month', 'three' => 'Last 3 months', 'six' => 'Last 6 months', 'year' => 'This year', 'profit' => 'Full Profit & Loss'],
        'visits' => ['actions' => 'Actions', 'edit' => 'Edit', 'ledger' => 'Ledger'],
        'day' => ['text' => 'Count the drawer, say what goes in the envelope, and save the day.', 'show' => 'Show', 'what' => 'Coin or note', 'many' => 'How many', 'amount' => 'Amount', 'coins' => 'Coins', 'notes' => 'Notes',
            'from' => 'Break from', 'to' => 'Break to', 'staff' => 'Add somebody who is not on the list yet'],
        'ledger' => ['account' => 'Create a new account', 'range' => 'Date Range', 'empty' => 'Leave empty to get all.'],
        'profit' => ['month' => 'One row per calendar month in the selected range.', 'week' => 'One row per ISO week (Monday to Sunday).', 'year' => 'One row per calendar year.'],
        'trial' => ['range' => 'Date Range'],
    ];

    public static function on(?object $u): bool
    {
        return OldWords::for($u);
    }

    /** Our word, or the old one for a shop that is matched to its old POS. */
    public static function say(?object $user, string $ours, string $page): string
    {
        return self::on($user) ? self::WORDS[$page][$ours] ?? $ours : $ours;
    }

    /** Choices with the old words, the old ones first in the old order. Keys are what is posted and stay as they are; a choice only we have stays, after the old ones. */
    public static function choices(?object $user, string $part, array $ours): array
    {
        if (!self::on($user)) return $ours;
        $old = [];
        foreach (self::WORDS[$part] ?? [] as $k => $word) if (array_key_exists($k, $ours)) $old[$k] = $word;
        return $old + $ours;
    }

    /** For the QA table and the tests: every old word in use. */
    public static function all(): array
    {
        return ['words' => self::WORDS, 'more' => self::MORE];
    }
}
