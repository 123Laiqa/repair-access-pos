<?php

namespace App\Services\Phones;

/**
 * The bulk sale page in the words and the order of a phone trader's old POS, where the page is "Create New Bulk Sales".
 * Same switch as OldWords (RA_PHONE_MATCH_SHOPS, off by default): with it off, every word and place on the page is ours, as before.
 *
 * Every old word here was read from the old screens (the owner's list "exact words and order", 31 Dec 2026, part B1), spelling and capitals
 * as they are there. Nothing is made up: what the list doesn't name keeps our word, and what only we have stays, after the old ones.
 * Only words and order change. What is posted to the server (the sale types, currencies, ways to pay, tax) stays exactly as it was, and so do
 * the checks before a save.
 */
final class OldSale
{
    /** Part of the page => [our word => the old word]. */
    private const WORDS = [
        'page' => ['Bulk sale' => 'Create New Bulk Sales', 'Date of sale' => 'Date', 'Customer' => 'Account', 'Search by name, or leave empty' => 'Select Account', 'Draft sales' => 'drafts', 'New account' => 'Or Create New',
            'Note on the receipt' => 'Note', 'Sale type' => 'Sale Type', 'Currency' => 'Currency', 'Pounds' => '£ GBP', 'How many for £1' => 'XR', 'Items' => 'Search sale items or', 'Add a product' => 'Quick Create Product', 'Paste many IMEIs' => 'Sell Bulk IMEIs',
            'Scan an IMEI' => 'IMEI/Barcode', 'Bank details' => 'Bank Details', 'Terms' => 'Terms And Conditions', 'Take payment' => 'Confirm Amount', 'Every item' => 'Sale Items - Total Qty:'],
        // The table of models, and the table of every item
        'models' => ['#' => 'SNO', 'Model' => 'Model', 'Quantity' => 'Qty', 'Price each' => 'Rate', 'Total' => 'Total', 'Grand total' => 'Grand Total'],
        'items' => ['IMEI' => 'IMEI', 'Item' => 'Item Details', 'Location' => 'Location', 'Quantity' => 'Qty'],
        // The pop-up after the main button: the sums, the ways to pay, the amount boxes, the buttons
        'pay' => ['Payment' => 'Confirm Entry Type', 'Items' => 'Total Amount', 'Discount' => 'Discount', 'Money' => '£', 'Amount' => 'Additional Payment', 'To pay' => 'Amount Due',
            'Print a draft' => 'Draft Print', 'Back' => 'Close', 'Finish sale' => 'Create Sales'],
        'paid' => ['Cash received' => 'Cash Amount', 'Card' => 'Card Amount', 'Left on their account' => 'Credit Amount', 'Bank account' => 'Bank Account', 'Bank' => 'Bank Amount'],
        // Many IMEIs at once
        'many' => ['IMEIs' => 'Imeis List', 'Add them all' => 'Add Items'],
        // A product that is not in stock yet
        'new' => ['Add to stock and to this sale' => 'Quick Create Product', 'Print labels' => 'Auto Print Barcode Label?', 'Place' => 'Send To', 'Tax' => 'Tax Category', 'Type' => 'Type', 'Make' => 'Make', 'Model' => 'Model', 'Grade' => 'Grade',
            'Capacity' => 'Capacity', 'Colour' => 'Colour', 'Extra info' => 'Extra Info', 'Quantity' => 'Quantity', 'What you paid each' => 'Purchase Price', 'Sale price each' => 'Sale Price',
            'IMEIs or serial numbers, one per line' => 'Multi IMEIs (comma separated or IMEI per line)', 'Leave it out' => 'Close', 'Add to this sale' => 'Add Item'],
        'account' => ['New account' => 'Create New Account', 'Name' => 'Company', 'Contact' => 'Contact Name', 'Currency' => 'Currency', 'Back' => 'Cancel', 'Add account' => 'Create Account'],
        // Choices: the value that is posted => the old word, in the old order
        'types' => ['Shop' => 'SHOP', 'Back Market' => 'BACK MARKET', 'Wholesale' => 'WHOLESALE'],
        'pays' => ['cash' => 'Cash', 'card' => 'Card', 'account' => 'Credit', 'bank' => 'Bank', 'split' => 'Split'],
        'currencies' => ['USD' => '$ USD', 'EUR' => '€ EUR', 'INR' => '₹ INR', 'PKR' => 'Rs PKR', 'AED' => 'AED AED'],
    ];

    /** Old words for a thing that has no words of ours on the page: small texts, the names a button shows when the pointer is on it, two choices. */
    public const MORE = [
        'date' => "Leave empty for today's date.", 'drafts' => 'All saved drafts', 'account' => 'Create a new account', 'rate' => 'Enter rate', 'product' => 'Quick Create Product',
        'many' => 'sell bulk IMEIs, it can be one IMEI per line or comma separated list of IMEIs', 'semicolon' => 'to search non-imei items type ; (semicolon)', 'total' => 'Total:', 'close' => 'Close',
        'serial' => 'IMEI Items (Phone, Tablets..)', 'other' => 'Non-IMEI (Accessories)', 'info' => 'Extra info',
        'draft' => 'Save the current lines as a draft and print a DRAFT receipt / PDF (no sale, no stock hold)',
    ];

    /** The columns of the list of every item: the old four in the old order, then ours, and the button that takes a line off at the end of the line, where the old one is. */
    public const ITEMS = ['imei', 'item', 'at', 'qty', 'info', 'cost', 'tax', 'price', 'off'];

    public static function on(?object $u): bool
    {
        return OldWords::for($u);
    }

    /** Our word, or the old one for a shop that is matched to its old POS. */
    public static function say(?object $u, string $ours, string $part = 'page'): string
    {
        return self::on($u) ? self::WORDS[$part][$ours] ?? $ours : $ours;
    }

    /** Choices with the old words, the old ones first in the old order. Keys are what is posted and stay as they are; a choice only we have stays, after the old ones. */
    public static function choices(?object $u, string $part, array $ours): array
    {
        if (!self::on($u)) return $ours;
        $old = [];
        foreach (self::WORDS[$part] ?? [] as $k => $word) if (array_key_exists($k, $ours)) $old[$k] = is_array($ours[$k]) ? [$word] + $ours[$k] : $word;
        return $old + $ours;
    }

    /** For the QA table and the tests: every old word in use. */
    public static function all(): array
    {
        return ['words' => self::WORDS, 'more' => self::MORE, 'items' => self::ITEMS];
    }
}
