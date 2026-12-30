<?php

namespace App\Support;

use App\Services\Switching\RaSwitchImport;
use PhpOffice\PhpSpreadsheet\Cell\{Coordinate, DataType};
use PhpOffice\PhpSpreadsheet\{Spreadsheet, Writer\Xlsx};
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * One Excel template for everything a shop uploads (owner, 30 Dec 2026: "one stock upload, repair upload, and everything upload option template").
 * A tab for each kind. Customers, repair jobs and past invoices use the switch import's own columns, so there is one set of names for them.
 */
final class RaUploadTemplate
{
    public const RECORDS = ['customers', 'tickets', 'invoices'];
    /** Ours to fill in when we hand a file back. Never read. */
    public const CHECK = 'Check this';

    private const OWN = [
        'stock' => ['Products and stock', [
            'name' => ['Product name', ['device', 'device name', 'phone', 'handset'], 'USB-C cable 1m'],
            'brand' => ['Brand', ['make', 'manufacturer'], ''],
            'storage' => ['Storage', ['capacity', 'gb', 'size', 'memory'], ''],
            'colour' => ['Colour', ['color'], ''],
            'condition' => ['Condition', ['grade', 'cosmetic grade'], ''],
            'sku' => ['SKU', ['part no', 'part number', 'stock code', 'item no', 'ref', 'model code'], 'CAB-USBC-1M'],
            'barcode' => ['Barcode', ['ean13', 'bar code'], ''],
            'category' => ['Category', [], 'Cables'],
            'price' => ['Selling price', ['sell', 'sell price', 'retail', 'our price', 'selling', 'rrp', 'srp', 'rrp inc vat', 'sales price', 'shop price', 'sell price (£)'], '9.99'],
            'price_ex_vat' => ['Selling price before VAT', [], ''],
            'cost' => ['Cost price', ['buy', 'buying price', 'trade', 'trade price', 'wholesale', 'wholesale price', 'dealer price', 'bought for', 'purchase', 'i pay', 'cost (£)', 'unit cost (£)', 'cost each', 'cost ex vat', 'trade price ex vat'], '2.50'],
            'vat' => ['VAT', [], '20%'],
            'quantity' => ['Quantity', ['count', 'on-hand', 'stock count', 'no in stock', 'units', 'pcs', 'how many', 'stock quantity'], '25'],
            'imei' => ['IMEI or serial', ['imei', 'imei number', 'imei/serial', 'imei / serial', 'serial', 'serial number', 'serial no', 'imei no', 'imei1', 's/n', 'serials'], ''],
        ]],
        'repairs' => ['Repair prices', [
            'brand' => ['Brand', ['make', 'manufacturer', 'device brand'], 'Apple'],
            'model' => ['Model', ['device', 'device model', 'phone', 'phone model', 'handset', 'model name', 'device name', 'mobile model'], 'iPhone 13'],
            'model_repair' => ['Model and repair together', [], ''],
            'repair' => ['Repair', ['service', 'repair type', 'repair name', 'fault', 'job', 'type of repair', 'work', 'part'], 'Screen'],
            'price' => ['Price', ['price', 'repair price', 'selling price', 'charge', 'our price', 'retail price', 'retail', 'price inc vat', 'total', 'price (£)', 'amount'], '89.99'],
        ]],
        'trade' => ['Trade-in prices', [
            'brand' => ['Brand', ['make', 'manufacturer'], 'Apple'],
            'model' => ['Model', ['device', 'device model', 'phone', 'handset', 'model name'], 'iPhone 13'],
            'storage' => ['Storage', ['capacity', 'gb', 'size', 'memory'], '128GB'],
            'colour' => ['Colour', ['color'], ''],
            'condition' => ['Condition', ['grade'], 'Good'],
            'offer' => ['We pay', ['offer', 'trade in price', 'trade-in price', 'buy price', 'buying price', 'we pay you', 'buyback price', 'trade in value', 'cash price', 'price'], '180'],
        ]],
    ];

    /** @return array<string, string> kind => the tab's name */
    public static function titles(): array
    {
        return array_map(fn ($s) => $s[0], self::OWN) + ['customers' => 'Customers', 'tickets' => 'Repair jobs', 'invoices' => 'Past invoices'];
    }

    /** @return array<string, array{0: string, 1: list<string>}> field => its heading here, and what other files call it */
    public static function fields(string $kind): array
    {
        if (!isset(self::OWN[$kind])) return array_map(fn ($f) => [$f[0], $f[1]], RaSwitchImport::FIELDS[$kind] ?? []);
        $out = [];
        foreach (self::OWN[$kind][1] as $k => [$name, $more]) $out[$k] = [$name, array_merge($kind === 'stock' ? RaSwitchImport::FIELDS['products'][$k][1] ?? [] : [], $more)];
        return $out;
    }

    public static function label(string $kind, string $field): string
    {
        return self::fields($kind)[$field][0] ?? $field;
    }

    /** Columns on the tab. The two that only help us read other people's files are left off. */
    public static function columns(string $kind): array
    {
        return array_values(array_diff(array_keys(self::fields($kind)), ['model_repair', 'price_ex_vat']));
    }

    /**
     * The template, empty, or filled with a converted file.
     * @param list<string> $kinds
     * @param ?array<string, list<array<string, string>>> $rows kind => rows of field => value, with 'check' for what still needs the person
     */
    public static function save(array $kinds, ?array $rows, string $to): void
    {
        $book = new Spreadsheet();
        try {
            $start = $book->getActiveSheet()->setTitle('Start here');
            foreach (self::guide($kinds, $rows !== null) as $y => $text) $start->setCellValueExplicit([1, $y + 1], $text, DataType::TYPE_STRING);
            $start->getColumnDimension('A')->setWidth(110); $start->getStyle('A1')->getFont()->setBold(true)->setSize(15); $start->getStyle('A1:A30')->getAlignment()->setWrapText(true);
            foreach ($kinds as $kind) {
                if ($rows !== null && empty($rows[$kind])) continue;
                $sheet = $book->createSheet()->setTitle(self::titles()[$kind]); $cols = self::columns($kind);
                $check = $rows !== null && array_filter($rows[$kind], fn ($r) => ($r['check'] ?? '') !== '');
                foreach ($cols as $x => $f) {
                    $at = Coordinate::stringFromColumnIndex($x + 1);
                    $sheet->setCellValueExplicit([$x + 1, 1], $name = self::label($kind, $f), DataType::TYPE_STRING);
                    $sheet->getColumnDimension($at)->setWidth(in_array($f, ['name', 'address', 'fault', 'notes'], true) ? 38 : max(13, mb_strlen($name) + 3));
                    // Text, so Excel never cuts an IMEI or drops the 0 a barcode starts with.
                    if (in_array($f, ['sku', 'barcode', 'imei', 'source_id', 'phone', 'mobile', 'customer_phone', 'customer_source_id', 'model'], true)) $sheet->getStyle($at.'2:'.$at.'2001')->getNumberFormat()->setFormatCode('@');
                }
                $wide = count($cols) + ($check ? 1 : 0); $end = Coordinate::stringFromColumnIndex($wide);
                if ($check) { $sheet->setCellValueExplicit([$wide, 1], self::CHECK, DataType::TYPE_STRING); $sheet->getColumnDimension($end)->setWidth(60); }
                $sheet->getStyle("A1:{$end}1")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
                $sheet->getStyle("A1:{$end}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('132C4C');
                $sheet->freezePane('A2');
                foreach ($rows[$kind] ?? [] as $y => $r) {
                    foreach ($cols as $x => $f) if (($v = (string) ($r[$f] ?? '')) !== '') self::put($sheet, $x + 1, $y + 2, $v, $f);
                    if (($r['check'] ?? '') !== '') { $sheet->setCellValueExplicit([$wide, $y + 2], $r['check'], DataType::TYPE_STRING); $sheet->getStyle('A'.($y + 2).":{$end}".($y + 2))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FBE2DD'); }
                }
            }
            $book->setActiveSheetIndex(count($kinds) && $book->getSheetCount() > 1 && $rows !== null ? 1 : 0);
            (new Xlsx($book))->save($to);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    /** Numbers as numbers, everything else as plain text: a cell that starts with = is never a formula here. */
    private static function put($sheet, int $x, int $y, string $v, string $field): void
    {
        $n = in_array($field, ['price', 'price_ex_vat', 'cost', 'offer', 'quantity', 'total', 'paid', 'item_price', 'item_qty'], true) && preg_match('/^\d{1,9}(\.\d{1,2})?$/D', $v);
        $sheet->setCellValueExplicit([$x, $y], $v, $n ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
        if ($n && str_contains($v, '.')) $sheet->getStyle([$x, $y])->getNumberFormat()->setFormatCode('0.00');
    }

    private static function guide(array $kinds, bool $filled): array
    {
        if ($filled) return ['Your file in our template', 'Rows in pink need something from you. The last column says what. Fill it in, then add this file to the Repair Agent chat.', 'Nothing changes in your POS until you press Load in the chat.'];
        $says = [
            'stock' => 'Products and stock: one row for each product. Selling price includes VAT. Quantity replaces the count you have now, so leave the whole column empty if you don\'t want your counts changed. For phones, tablets and laptops use one row for each device, with its own IMEI or serial number.',
            'repairs' => 'Repair prices: one row for each model and repair. The price is what your customer pays. Models you don\'t have yet are added.',
            'trade' => 'Trade-in prices: what you pay a customer for their device. The condition must be one you use already.',
            'customers' => 'Customers: a name, and a phone number or email if you have one.', 'tickets' => 'Repair jobs: old or open jobs from another system. Each needs its ticket number and its customer.', 'invoices' => 'Past invoices: kept as records to look up. They are not counted in your sales.'];
        $eg = [];
        foreach (array_intersect(['stock', 'repairs', 'trade'], $kinds) as $k) $eg[] = self::titles()[$k].', for example: '.implode(', ', array_filter(array_map(fn ($f, $x) => $x[2] === '' ? null : $x[0].' '.$x[2], array_keys(self::OWN[$k][1]), self::OWN[$k][1])));
        return ['Upload template', 'Fill in only the tabs and columns you need and leave the rest empty. Keep the headings as they are.', ...array_values(array_intersect_key($says, array_flip($kinds))), '', ...$eg, '',
            'Then add this file to the Repair Agent chat. You see what would change first. Nothing changes in your POS until you press Load.'];
    }
}
