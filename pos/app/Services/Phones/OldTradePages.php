<?php

namespace App\Services\Phones;

/**
 * The buying and selling pages of the phone trader screens in the words and the order of a trader's old POS: its "Purchases" and "Sales" groups
 * (parcels, returns both ways, sale orders, trade-ins, the list of sales) and the pages that open from their lists.
 * Same switch as OldWords (RA_PHONE_MATCH_SHOPS, off by default): with it off, every word and place on these pages is ours, as before.
 *
 * Every old word here was read from the old screens (the owner's list "exact words and order", 31 Dec 2026, parts C1, C2, C35 to C52 and D2, D3),
 * spelling and capitals as they are there. Nothing is made up: what the list doesn't name keeps our word, and what only we have stays, after the
 * old ones. Only words and order change. What is posted to the server and every check before a save stay exactly as they were.
 */
final class OldTradePages
{
    /** Page, or part of a page => [our word => the old word]. */
    private const WORDS = [
        // C35 "Add New Parcel" and C36 "Import Parcel": one page of ours takes a delivery, typed or from a file
        'add' => ['Stock in' => 'Add New Parcel', 'Supplier' => 'Account', 'New supplier' => 'Create a new account', 'Phones expected' => 'IMEI Quantity', 'Other accessories, only noted' => 'Other Quantity',
            'Put them in' => 'Send To', 'From Excel' => 'Import Parcel', 'Download the example' => 'Download Sample', 'Check the file' => 'Show Imports!'],
        // D3, a parcel opened from the list: the numbers at the top, the box that changes it
        'delivery' => ['Phones' => 'Qty', 'Average total cost' => 'Avg Cost / Device', 'Supplier' => 'New Account', 'Date' => 'New Date', 'Save' => 'Confirm Change'],
        'delivery-items' => ['Model' => 'Item', 'Quantity' => 'Qty', 'Average purchase' => 'Rate', 'Average total cost' => 'Avg Cost'],
        'delivery-phones' => ['Phone' => 'Item Detail', 'Place' => 'Current Location'],
        'delivery-other' => ['Item' => 'Item Detail'],
        // C1 (and C49) "Create New Sales Return": many phones back from customers
        'return-customer' => ['Customer return' => 'Create New Sales Return', 'Customer' => 'Account', 'Search by name, or leave empty' => 'Select Account', 'New account' => 'Or Create New', 'Put them in' => 'Send To',
            'What happened' => 'Note', 'IMEI, or paste many' => 'IMEI/Barcode', 'Check these' => 'Confirm Amount', 'Item' => 'Item Details', 'Return' => 'Create Sales Return',
            'Cash' => 'Cash Amount', 'Card' => 'Card Amount', 'Bank' => 'Bank Amount'],
        // C40 "Create New Bulk Purchase Return": many phones back to a supplier
        'return-supplier' => ['Return to supplier' => 'Create New Bulk Purchase Return', 'Supplier' => 'Account', 'Why' => 'Note', 'Credit for each phone' => 'Purchase Price', 'IMEI, or paste many' => 'IMEI/Barcode',
            'Check these' => 'Create!', 'Item' => 'Item Details', 'Place' => 'Location', 'Return' => 'Create Purchase Return', 'Bank account' => 'Bank Account'],
        // D2 "Sale Return Details"
        'returned' => ['Customer return' => 'Sale Return Details', 'Item' => 'Item Detail', 'Price' => 'Rate', 'Went to' => 'Location', 'Why:' => 'Note:'],
        // C45 "Create New Sale Order"
        'order' => ['New order' => 'Create New Sale Order', 'Customer' => 'Account', 'New account' => 'Create a new account', 'Sale type' => 'Order Type', 'Items' => 'Add item to the order', 'Lines from Excel' => 'Import Items from Excel',
            'Example file' => 'Download template', 'VAT' => 'Tax Cat', 'Quantity' => 'Qty', 'Price' => 'Rate', 'Bank details' => 'Bank Details', 'Terms' => 'Terms And Conditions', 'Save order' => 'Create Sale Order!'],
        // C2 (and C51) the trade-in page: the seller, what is bought, what is sold back, the foot
        'trade-in' => ['Name' => 'Name *', 'Draft sales' => 'drafts', 'Items' => 'What changes hands', 'You buy' => 'Trade in (we buy)', 'You sell' => 'Sell (optional)', 'IMEI or serial' => 'IMEI *', 'Make' => 'Manufacturer *', 'Model' => 'Model *',
            'You give, £' => 'Buy price', 'You will sell it for, £' => 'Sell price', 'Goes to' => 'Location', 'Technician' => 'Technician *', 'Quantity' => 'Qty *', 'You give each, £' => 'Buy price',
            'IMEI, or ; and a name for accessories' => 'IMEI/Barcode', 'Declaration and payment' => 'Seller ID & declaration', 'Front of the ID' => 'ID document — front', 'Back of the ID' => 'ID document — back'],
        'trade-in-bought' => ['Type' => 'Kind', 'Goes to' => 'Location', 'Quantity' => 'Qty', 'You give' => 'Buy price', 'Total' => 'Line total'],
        'trade-in-sold' => ['Item' => 'Item Details', 'Quantity' => 'Qty', 'Price each' => 'Rate'],
        'trade-in-foot' => ['You buy' => 'Bought from seller', 'You sell' => 'Sold to seller', 'To settle' => 'Net to settle'],
        // Currency and rate, the same on every one of these pages
        'currency' => ['Currency' => 'Currency', 'Pounds' => '£ GBP', 'How many for £1' => 'XR'],
        // The buttons in a row of a list: C37 and C38 parcels, C44 sales, C50 sale returns
        'deliveries-row' => ['Print on A4' => 'A4', 'View or edit' => 'View/Edit', 'Mark as finished' => 'Mark as processed', 'Open again for late phones' => 'Mark as unprocessed'],
        'sales-row' => ['Print receipt' => 'Receipt Printer', 'Invoice on A4' => 'A4', 'Email the PDF' => 'Email PDF', 'View' => 'View', 'Excel with IMEIs' => 'Download Excel', 'Email the Excel' => 'Email Excel'],
        'returns-row' => ['Print on A4' => 'A4', 'View' => 'View'],
        // Choices: the value that is posted => the old word, in the old order
        'places' => ['qc' => 'QualityControl', 'in_stock' => 'Stock', 'technician' => 'Technician', 'unprocessed' => 'UnProcessed'],
        'pays' => ['cash' => 'Cash', 'card' => 'Card', 'account' => 'Credit', 'bank' => 'Bank', 'split' => 'Split'],
        'currencies' => ['USD' => '$ USD', 'EUR' => '€ EUR', 'INR' => '₹ INR', 'PKR' => 'Rs PKR', 'AED' => 'AED AED'],
    ];

    /** Old words for a thing that has no words of ours on the page: headings, small texts, grey words in a box, a column or a sum only the old page names. */
    public const MORE = [
        'rate' => 'Enter rate', 'action' => 'Action',
        // D3
        'grand' => 'Grand total', 'extra' => 'Total Extra Costs', 'amount' => 'Amount', 'extras' => 'Extra Costs',
        // D2
        'id' => 'Id',
        // C40
        'add' => 'Add items',
        // C37
        'more' => 'Add Items',
        // C2
        'required' => 'Required', 'optional' => 'Optional', 'drafts' => 'All saved drafts', 'imeis' => 'IMEI Items (Phone, Tablet, Watch..)', 'other' => 'Non-IMEI (Accessories)', 'one' => 'One row per phone, identified by its IMEI.',
        'scan' => 'Scan or type', 'make' => 'Select a Make', 'model' => 'Select a Model', 'grade' => 'Select grade', 'capacity' => 'Capacity', 'colour' => 'Colour', 'info' => 'Extra info', 'sell' => 'optional',
        'back' => 'Optional — only if the seller is buying from you in the same visit.', 'semicolon' => 'to search non-imei items type ; (semicolon)', 'bought' => 'Bought total', 'sold' => 'Sold total',
        'photo' => "Photo of the seller's ID (optional) and their acceptance of the declaration.", 'nothing' => 'Nothing to settle', 'none' => 'Add at least one trade-in item (step 2)',
    ];

    /** The order of the columns on a customer's order: the old ones in the old order, then our number of the line, and the button that takes a line off at the end, where the old one is. */
    public const ORDER_LINE = ['tax', 'type', 'make', 'model', 'grade', 'item', 'quantity', 'price', 'total', 'number', 'off'];

    public static function on(?object $u): bool
    {
        return OldWords::for($u);
    }

    /** Our word, or the old one for a shop that is matched to its old POS. */
    public static function say(?object $u, string $ours, string $page): string
    {
        return self::on($u) ? self::WORDS[$page][$ours] ?? $ours : $ours;
    }

    /** Choices with the old words, the old ones first in the old order. Keys are what is posted and stay as they are; a choice only we have stays, after the old ones. */
    public static function choices(?object $u, string $part, array $ours): array
    {
        if (!self::on($u)) return $ours;
        $old = [];
        foreach (self::WORDS[$part] ?? [] as $k => $word) if (array_key_exists($k, $ours)) $old[$k] = is_array($ours[$k]) ? [$word] + $ours[$k] : $word;
        return $old + $ours;
    }

    /**
     * The buttons of one row of a list, [[words, link, picture, more]]: the old words, the old ones first in the old order. A button only we have stays,
     * after the old ones. With $inPlace every button stays where it is and only the words change: for a row that is in the old order already.
     */
    public static function buttons(?object $u, string $part, array $do, bool $inPlace = false): array
    {
        $map = self::WORDS[$part] ?? [];
        if (!$map || !self::on($u)) return $do;
        if ($inPlace) return array_map(fn ($b) => [$map[$b[0]] ?? $b[0]] + $b, $do);
        $old = $ours = [];
        foreach ($do as $b) isset($map[$b[0]]) ? $old[array_search($b[0], array_keys($map), true)] = [$map[$b[0]]] + $b : $ours[] = $b;
        ksort($old);
        return [...$old, ...$ours];
    }

    /** For the QA table and the tests: every old word in use. */
    public static function all(): array
    {
        return ['words' => self::WORDS, 'more' => self::MORE, 'order_line' => self::ORDER_LINE];
    }
}
