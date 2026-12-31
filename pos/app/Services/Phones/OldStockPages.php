<?php

namespace App\Services\Phones;

/**
 * The stock, price, stock alert, place and item pages in the words and the order of a phone trader's old POS.
 * Same switch as OldWords (RA_PHONE_MATCH_SHOPS, off by default): with it off, every word and place on these pages is ours, as before.
 *
 * Every old word here was read from the old screens (the owner's list "exact words and order", 31 Dec 2026: part B3 to B5, C6, C25 to C27,
 * C29 to C31, C34 and D4), spelling and capitals as they are there. Nothing is made up: what the list doesn't name keeps our word, and what
 * only we have stays, after the old ones. Only words and order change. What a form posts, and every check before a save, stay as they were.
 * The headings of the lists themselves are in OldWords::LISTS.
 */
final class OldStockPages
{
    /** Page => [our word => the old word]. */
    private const WORDS = [
        // Stock > IMEI Stock: "Stock List", the page that groups the phones
        'tree' => ['Stock list' => 'Stock List', 'Export' => 'Excel', 'Group by' => 'Grouping', 'Ready' => 'AvailableStock'],
        // "View IMEI List", and Items > IMEI Items
        'stock' => ['Phones in stock' => 'ITEMS IN STOCK', 'Print labels' => 'Print Selected Labels', 'Label size' => 'Choose label size'],
        // Stock > Non-IMEI Stock (list)
        'other' => ['Other items by supplier' => 'ITEMS IN NON-IMEI STOCK', 'Print labels' => 'Print Selected Labels', 'Label size' => 'Choose label size'],
        // Rate & Costs > Add Bulk Extra Cost/Info, and the buttons on a row of Items with Extra Costs
        'costs' => ['What for' => 'Description', 'Screen' => 'Type or select description', 'Cost for each phone' => 'Amount', '£' => '0.00', 'Extra info on the phone' => 'Extra Info Line', 'Leave empty to keep it' => 'Type or select extra info',
            'IMEI' => 'IMEI/Barcode', 'Open this phone' => 'Open item details', 'Take this cost off' => 'Delete this extra cost'],
        // Stock Alert > IMEI
        'levels' => ['Every model' => 'Show All', 'Low' => 'Show Items Below Stock Minimum Level Only'],
        // Stock Alert > Sold vs Stock; the last one is the button of Purchases > Reorder, which is this page of ours too
        'reorder' => ['Show' => 'Show Report', 'Put the ticked items on a draft order' => 'Add ticked to a purchase order'],
        // Locations > View, with Create and "Update Location" on the same page
        'place' => ['Places' => 'Locations List', 'New place' => 'Name', 'Phones there' => 'Location Type', 'Can be sold' => 'Stock', 'Add' => 'Create!', 'Rename' => 'Update!', 'New name' => 'Name'],
        // Items > Manufacturers, Item Models, Item Gradings
        'make' => ['Makes' => 'Manufacturers'],
        'model' => ['Models' => 'Item Models'],
        'grade' => ['Grades' => 'Item Gradings'],
    ];

    /** Choices: the value that is posted => the old word, in the old order. */
    private const CHOICES = [
        // The boxes under "Grouping", top to bottom
        'grouping' => ['make' => 'Manufacturer', 'model' => 'Model', 'grade' => 'Grade', 'capacity' => 'Capacity', 'colour' => 'Colour'],
        'levels' => ['' => 'Show All', 'low' => 'Show Items Below Stock Minimum Level Only'],
    ];

    /** Old words for a thing that has no words of ours on the page: small texts, a button's name, a pop-up's title, the lists under a heading. */
    public const MORE = [
        'list' => 'View IMEI List', 'actions' => 'Actions', 'details' => 'View Details', 'barcode' => 'Print Barcode', 'price' => 'Update Sale Price', 'costs' => 'Extra Costs', 'info' => 'Update Extra Info', 'select' => 'Select..',
        'cost' => "added to the device's cost (repairs, parts)", 'both' => 'Needs both a description and an amount. Leave both empty to add no cost.', 'label' => 'printed on the barcode label',
        // The old line has an example between its two sentences, which the owner's list leaves out.
        'replaces' => "Replaces the device's current extra info.", 'keep' => 'Leave empty to keep it as is.',
        'rows' => 'Rows:', 'total' => 'Total extra cost:', 'devices' => 'Devices getting extra info:', 'open' => 'Open Extra Costs',
        'click' => 'Click on Set-Min-Qty field to set the quantity for a specific item', 'difference' => 'Differnce Stock-MinQty', 'set' => 'Set Qty',
        'range' => 'Date range', 'week' => 'Last 7 days', 'weeks' => 'Last 2 weeks', 'month' => 'Last 1 month',
        'create' => 'Create New Location', 'update' => 'Update Location',
        'models' => 'View Models', 'items' => 'View IMEI Items', 'disable' => 'Disable', 'name' => 'Correct a mistyped name', 'grade' => 'Correct a mistyped grade name',
    ];

    /** The list under "Category" on the list of single phones, and under "Type" on Items Set Rate (IMEI), which has no "Computer". */
    public const TYPES = ['Phone', 'Tablet', 'Computer', 'Watch', 'Earbuds', 'Console', 'Gadget', 'Misc'];

    /** How the grouped page is grouped when nothing is chosen: the old order of the boxes under "Grouping". */
    public const GROUPING = ['make', 'model', 'grade', 'capacity', 'colour'];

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
        foreach (self::CHOICES[$part] ?? [] as $k => $word) if (array_key_exists($k, $ours)) $old[$k] = $word;
        return $old + $ours;
    }

    /**
     * The buttons on a row of Items with Extra Costs: the phone's own page, then its extra costs (our page for adding one, with the list under
     * it cut down to this phone), then the bin. Returns what turns a row's buttons into that, or leaves them alone with the switch off.
     * @return \Closure(string, list<array>): list<array>
     */
    public static function costRow(?object $u): \Closure
    {
        if (!self::on($u)) return fn (string $serial, array $do) => $do;
        return function (string $serial, array $do) {
            $out = [];
            foreach ($do as $b) {
                $b[0] = self::WORDS['costs'][$b[0]] ?? $b[0];
                $out[] = $b;
                if ($b[2] === 'eye') $out[] = [self::MORE['open'], route('ra.phones.costs', ['imeis' => $serial, 'f' => ['serial' => $serial]]), 'cost', []];
            }
            return $out;
        };
    }

    /**
     * The buttons on a row of makes, models, grades or places, in the old order with the old names: the list of what belongs to the name first,
     * the pencil before "Disable" where the old POS has both. "Offer it again" has no old word, and stays.
     * @param list<array> $do [[words, link, picture, more]]
     */
    public static function nameRow(?object $u, string $of, string $name, array $do): array
    {
        if (!self::on($u)) return $do;
        $by = [];
        foreach ($do as $b) $by[$b[2]] = $b;
        // A place has no "Disable" on its row there: it is switched off on "Update Location".
        if (isset($by['shut']) && $of !== 'place') $by['shut'][0] = self::MORE['disable'];
        // The old POS corrects a model's or a grade's name from the name itself; here that is the pencil.
        if (isset($by['pen']) && in_array($of, ['model', 'grade'], true)) $by['pen'][0] = self::MORE[$of === 'model' ? 'name' : 'grade'];
        $first = match ($of) {
            'make' => [[self::MORE['models'], route('ra.phones.names', ['of' => 'model', 'f' => ['make' => $name]]), 'sheet', []]],
            'model', 'grade' => [[self::MORE['items'], route('ra.phones.items', ['f' => [$of => $name]]), 'label', []]],
            default => [],
        };
        $order = in_array($of, ['make', 'place'], true) ? ['pen', 'shut', 'open'] : ['shut', 'open', 'pen'];
        return [...$first, ...array_values(array_filter(array_map(fn ($k) => $by[$k] ?? null, $order)))];
    }

    /** For the QA table and the tests: every old word in use. */
    public static function all(): array
    {
        return ['words' => self::WORDS, 'choices' => self::CHOICES, 'more' => self::MORE, 'types' => self::TYPES, 'grouping' => self::GROUPING];
    }
}
