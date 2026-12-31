<?php

namespace App\Services\Phones;

/**
 * The pages under "Shop Repairs", "Item Movement" and "Users", and "AI Reporting" and "Settings", in the words and the order of a phone
 * trader's old POS. Same switch as OldWords (RA_PHONE_MATCH_SHOPS, off by default): with it off, every word and place on these pages is ours.
 *
 * Every old word here was read from the old screens (the owner's list "exact words and order", 31 Dec 2026, pages C3, C53 to C61, C64 to C66,
 * C68 and C71 to C75), spelling and capitals as they are there. Nothing is made up: what the list doesn't name keeps our word, and what only
 * we have stays, after the old ones. A small text of the old POS is here only where it is also true of our page. Only words and order change:
 * what is posted to the server and every check before a save stay exactly as they were.
 */
final class OldRepairPages
{
    /** Page => [our word => the old word]. */
    private const WORDS = [
        // The name of the group, over every repair page
        'group' => ['Shop repairs' => 'Shop Repairs'],
        // C3 and C53 "New Shop Repair"
        'new' => ['Book in' => 'Create New Shop Repair', 'Mobile' => 'Mobile Number', 'Note' => 'Note'],
        // C54 "View Repairs Pending", C55 "All Shop Repairs", C56 "Customer View": the title over each list
        'lists' => ['Repairs pending' => 'Shop Repairs Pending', 'All repairs' => 'All Shop Repairs', 'Repairs by customer' => 'Shop Repairs Customers'],
        // C57 "Handover Report", C58 "Repairs Summary Report", C59 "Repairs by Client": the title of each, then the words they share
        'report-title' => ['Handed over' => 'Shop Handover Report', 'Day by day' => 'Repairs Summary Report', 'Customers' => 'Shop Repairs by Client'],
        'report' => ['From' => 'Date Range', 'Show' => 'Run Report', 'Count by' => 'Count by'],
        // C60 "Scan to Add Repair"
        'scan' => ['Open a repair' => 'Scan to Add Repair', 'Repair label, number or IMEI' => 'Scan a repair label to record its repair', 'RA-R16' => 'Scan barcode…'],
        // C61 "Scan to Hand Over", and its pop-up "Take Payment"
        'handover' => ['Hand over' => 'Scan to Hand Over', 'Repair label, number or IMEI' => 'Scan items to hand over', 'RA-R16' => 'Scan or type barcode…', 'Add' => 'Add'],
        'pay' => ['Hand over' => 'Take Payment', 'How it is paid' => 'Payment Method', 'Cash' => 'Cash Amount', 'Card' => 'Card Amount', 'Bank' => 'Bank Amount', 'Bank account' => 'Bank Account', 'Back' => 'Cancel'],
        'pay-yes' => ['Hand over' => 'Confirm Hand Over'],
        // C65 "Move Items / Extra Cost & Info"
        'move-title' => ['Move phones' => 'Move Items / Extra Cost & Info'],
        'move-heads' => ['Where to' => 'Move to', 'Grade and colour' => 'Device changes', 'Extra cost' => 'Extra cost', 'Extra info' => 'Extra info', 'Scan phones' => 'Scan devices'],
        'move' => ['Move to' => 'Location', 'New grade' => 'New Grade', 'New colour' => 'New Colour', 'What for' => 'Description', 'Extra cost each' => 'Amount', '£' => '0.00', 'Extra info' => 'Extra Info Line', 'IMEI' => 'IMEI/Barcode', 'Add' => 'Look up and add',
            'Test result' => 'QC / repair result', 'Note for all of them' => 'Note', 'Note' => 'Optional, saved on each row', 'Move phones' => 'Move Items'],
        // C66 "Item Move Logs", C68 "Movement Summary Table", C64 "Repair Summary": the title over each view of the move log
        'moves' => ['' => 'Item Movement Logs', 'model' => 'Item Movement Summary Table', 'tech' => 'Repair Items Summary'], // by the view that is chosen
        // C71 "View Activity", C72 "View Whatsapp Activity"
        'people' => ['User activity' => 'Users Activity'],
        'sent' => ['Invoices sent' => 'WhatsApp Log'],
        // C73 "AI Reporting"
        'ask' => ['Ask' => 'AI Reporting', 'Ask about your sales' => 'Ask a question about your data', 'Profit by customer last month' => 'e.g. Top 10 products sold this month, Total sales by customer this week...'],
        // C75 "Settings": the page, and the settings of ours that are the same setting there
        'settings' => ['Phone settings' => 'Settings', 'Save' => 'Save Settings', 'Country on a new account' => 'DEFAULT COUNTRY FOR NEW ACCOUNTS', 'Note on a bulk sale' => 'Require a note on sales with a device', 'Customer returns go to' => 'Sale return default location',
            'New stock goes to' => 'New parcel default location', 'Opening an IMEI from a list' => 'Items detail on new page', 'Searching accessories on a bulk sale' => 'Do an exact match on Non-IMEI search', 'A repair without a price prints' => "Show 'TBC' for unpriced repairs",
            'Handing over a repaired device' => 'Require parts to be recorded on a repair', 'Trade-ins go to' => 'Trade-in default location'],
        // C75 "Settings", the parts "About", "Notes & Terms", "Bank Account Details" and "Trade-ins", which are our page of invoice wording
        'wording' => ['Save' => 'Save Settings', 'Logo and title' => 'About', 'Logo' => 'Logo', 'Title on an invoice' => 'INVOICE PDF TITLE', 'Invoices and receipts' => 'Notes & Terms', 'Delivery address on orders to suppliers' => 'Delivery address',
            'Terms on orders to suppliers' => 'Purchase terms conditions', 'Invoice terms' => 'PDF sales terms', 'Till receipt terms' => 'Receipt printer sales terms', 'Terms on repair booking papers' => 'Receipt printer repair terms', 'Payment note' => 'Payment note',
            'Bank details' => 'BANK ACCOUNT DETAILS GBP', 'Bank details for sales in dollars' => 'Bank account details USD', 'Bank details for sales in euros' => 'Bank account details EUR', 'What a trade-in seller agrees to' => 'Trade-in seller declaration'],
        // Choices: the value that is posted => the old word, in the old order
        'ways' => ['cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank', 'split' => 'Split'],
        'count' => ['in' => 'Booked date', 'fixed' => 'Repaired date', 'handed' => 'Handed over date'],
        'places' => ['qc' => 'QualityControl', 'in_stock' => 'Stock', 'technician' => 'Technician', 'unprocessed' => 'UnProcessed'],
    ];

    /** Old words for a thing that has no words of ours on the page: small texts, headings over a group of boxes. Each is true of our page too. */
    public const MORE = [
        'report' => ['date' => 'Leave empty for today only.', 'print' => 'Print / PDF', 'count' => 'Booked, repaired or handed over.'],
        // %d is how many repairs are on the list
        'handover' => ['go' => 'Hand Over (%d)', 'split' => 'The cash, card and bank amounts must add up to the payment.', 'settle' => 'Settles the balance for the scanned repairs.'],
        'move' => ['to' => 'where every scanned device goes', 'changes' => 'optional regrade / recolour', 'cost' => "optional — added to the device's cost",
            'both' => 'Leave both empty to add no cost. When used, needs both a description and an amount (repairs, parts).', 'info' => "Leave empty to keep the device's current line. When set, replaces it."],
        'ask' => ['try' => 'Try asking:'],
        'wording' => ['bank' => 'Bank Account Details', 'trade' => 'Trade-ins'],
    ];

    /**
     * The settings of ours that are a Yes or No there: our setting => [the value of ours that is "Yes", the one that is "No"].
     * The rest of the old list are places, see 'places'.
     */
    public const YES_NO = ['note' => ['yes', 'no'], 'detail' => ['new', 'same'], 'exact' => ['yes', 'no'], 'no_price' => ['tbc', 'quote'], 'parts' => ['yes', 'no']];

    /** The settings the old page has too, in its order. Ours that it doesn't have follow, in our order. */
    public const SETTINGS = ['country', 'note', 'return_place', 'place', 'detail', 'exact', 'no_price', 'parts', 'trade_place'];

    /** Our page of invoice wording in the old order: a heading, then the boxes under it. */
    public const WORDING = ['Logo and title' => ['logo', 'invoice_title'], 'Invoices and receipts' => ['order_to', 'order_terms', 'invoice_terms', 'receipt_terms', 'repair_terms', 'payment_note'], 'bank' => ['bank_details', 'bank_usd', 'bank_eur'], 'trade' => ['seller_words']];

    public static function on(?object $u): bool
    {
        return OldWords::for($u);
    }

    /** Our word, or the old one for a shop that is matched to its old POS. */
    public static function say(?object $u, string $ours, string $page): string
    {
        return self::on($u) ? self::WORDS[$page][$ours] ?? $ours : $ours;
    }

    /** The old word that goes with a choice of ours, such as the view of a list, where the page has one title of ours for all of them. */
    public static function title(?object $u, string $page, string $key, string $ours): string
    {
        return self::on($u) ? self::WORDS[$page][$key] ?? $ours : $ours;
    }

    /** A small text or heading the old page has and ours has no words for. Empty for everybody else. */
    public static function more(?object $u, string $page, string $key): string
    {
        return self::on($u) ? self::MORE[$page][$key] ?? '' : '';
    }

    /** Choices with the old words, the old ones first in the old order. Keys are what is posted and stay as they are; a choice only we have stays, after the old ones. */
    public static function choices(?object $u, string $part, array $ours): array
    {
        if (!self::on($u)) return $ours;
        $old = [];
        foreach (self::WORDS[$part] ?? [] as $k => $word) if (array_key_exists($k, $ours)) $old[$k] = $word;
        return $old + $ours;
    }

    /** One setting's choices: "Yes" and "No" in that order where the old POS asks it so, the old names of the places where it asks for a place. */
    public static function setting(?object $u, string $key, array $ours): array
    {
        if (!self::on($u) || !in_array($key, self::SETTINGS, true)) return $ours;
        if (!isset(self::YES_NO[$key])) return self::choices($u, 'places', $ours);
        [$yes, $no] = self::YES_NO[$key];
        return isset($ours[$yes], $ours[$no]) ? [$yes => 'Yes', $no => 'No'] + $ours : $ours;
    }

    /** Keys in the old order, the old ones first; the rest follow as they were. */
    public static function order(?object $u, array $keys, array $old): array
    {
        return self::on($u) ? [...array_values(array_intersect($old, $keys)), ...array_values(array_diff($keys, $old))] : $keys;
    }

    /** For the QA table and the tests: every old word in use. */
    public static function all(): array
    {
        return ['words' => self::WORDS, 'more' => self::MORE, 'yes_no' => self::YES_NO, 'settings' => self::SETTINGS, 'wording' => self::WORDING];
    }
}
