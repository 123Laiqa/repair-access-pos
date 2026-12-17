<?php

namespace App\Services;

use App\Support\RaCode128;
use Illuminate\Support\Facades\DB;

/** Product, shelf and repair ticket labels printed from the browser on A4 sheets or a label printer. */
final class RaLabels
{
    /** Sheet layouts in millimetres. */
    public const LAYOUTS = [
        'a4_65' => ['name' => 'A4 sheet, 65 labels (38 x 21 mm)', 'page' => 'A4', 'cols' => 5, 'rows' => 13, 'w' => 38.1, 'h' => 21.2, 'top' => 10.7, 'left' => 4.7, 'gapx' => 2.5, 'gapy' => 0],
        'a4_24' => ['name' => 'A4 sheet, 24 labels (64 x 34 mm)', 'page' => 'A4', 'cols' => 3, 'rows' => 8, 'w' => 63.5, 'h' => 33.9, 'top' => 13.1, 'left' => 7.2, 'gapx' => 2.5, 'gapy' => 0],
        'roll_50x25' => ['name' => 'Label printer roll (50 x 25 mm)', 'page' => '50mm 25mm', 'cols' => 1, 'rows' => 1, 'w' => 50, 'h' => 25, 'top' => 0, 'left' => 0, 'gapx' => 0, 'gapy' => 0],
        'shelf_a4_21' => ['name' => 'Shelf edge, A4 sheet of 21 (70 x 42 mm)', 'page' => 'A4', 'cols' => 3, 'rows' => 7, 'w' => 70, 'h' => 42.3, 'top' => 0, 'left' => 0, 'gapx' => 0, 'gapy' => 0],
        // Broad presets added 17 Dec 2026. Existing keys above are unchanged so saved habits keep working.
        'a4_21' => ['name' => 'A4 sheet, 21 labels (63.5 x 38.1 mm)', 'page' => 'A4', 'cols' => 3, 'rows' => 7, 'w' => 63.5, 'h' => 38.1, 'top' => 15.1, 'left' => 7.2, 'gapx' => 2.5, 'gapy' => 0],
        'a4_14' => ['name' => 'A4 sheet, 14 labels (99.1 x 38.1 mm)', 'page' => 'A4', 'cols' => 2, 'rows' => 7, 'w' => 99.1, 'h' => 38.1, 'top' => 15.1, 'left' => 4.7, 'gapx' => 2.5, 'gapy' => 0],
        'a4_8' => ['name' => 'A4 sheet, 8 labels (99.1 x 67.7 mm)', 'page' => 'A4', 'cols' => 2, 'rows' => 4, 'w' => 99.1, 'h' => 67.7, 'top' => 13.1, 'left' => 4.7, 'gapx' => 2.5, 'gapy' => 0],
        'roll_38x25' => ['name' => 'Thermal roll (38 x 25 mm)', 'page' => '38mm 25mm', 'cols' => 1, 'rows' => 1, 'w' => 38, 'h' => 25, 'top' => 0, 'left' => 0, 'gapx' => 0, 'gapy' => 0],
        'roll_40x30' => ['name' => 'Thermal roll (40 x 30 mm)', 'page' => '40mm 30mm', 'cols' => 1, 'rows' => 1, 'w' => 40, 'h' => 30, 'top' => 0, 'left' => 0, 'gapx' => 0, 'gapy' => 0],
        'roll_57x32' => ['name' => 'Thermal roll (57 x 32 mm)', 'page' => '57mm 32mm', 'cols' => 1, 'rows' => 1, 'w' => 57, 'h' => 32, 'top' => 0, 'left' => 0, 'gapx' => 0, 'gapy' => 0],
        'roll_62x29' => ['name' => 'Brother-style 62 mm roll (62 x 29 mm)', 'page' => '62mm 29mm', 'cols' => 1, 'rows' => 1, 'w' => 62, 'h' => 29, 'top' => 0, 'left' => 0, 'gapx' => 0, 'gapy' => 0],
        'roll_100x50' => ['name' => 'Thermal roll (100 x 50 mm)', 'page' => '100mm 50mm', 'cols' => 1, 'rows' => 1, 'w' => 100, 'h' => 50, 'top' => 0, 'left' => 0, 'gapx' => 0, 'gapy' => 0],
        'roll_102x152' => ['name' => 'Shipping label (102 x 152 mm, 4 x 6 in)', 'page' => '102mm 152mm', 'cols' => 1, 'rows' => 1, 'w' => 102, 'h' => 152, 'top' => 0, 'left' => 0, 'gapx' => 0, 'gapy' => 0],
    ];
    public const A4 = [210, 297];
    public const MAX_LABELS = 650;

    public static function available(): bool
    {
        return (bool) config('ra_website_widget.labels_enabled');
    }

    public static function presetsInstalled(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable('ra_label_presets');
    }

    /** Saved custom sizes for the shop, keyed "custom:<id>", in the same shape as LAYOUTS. */
    public static function customLayouts(int $shopId): array
    {
        if (!self::presetsInstalled()) return [];
        $out = [];
        foreach (DB::table('ra_label_presets')->where('ra_shop_id', $shopId)->orderBy('printer')->orderBy('name')->get() as $p) {
            $out['custom:'.$p->id] = self::layoutFrom($p) + ['id' => (int) $p->id, 'printer' => $p->printer];
        }
        return $out;
    }

    public static function layoutFrom(object $p): array
    {
        $landscape = $p->orientation === 'landscape';
        $w = (float) ($landscape ? $p->h_mm : $p->w_mm); $h = (float) ($landscape ? $p->w_mm : $p->h_mm);
        $roll = $p->page === 'roll';
        return ['name' => $p->printer.' · '.$p->name.' ('.self::mm($w).' x '.self::mm($h).' mm'.($landscape ? ', landscape' : '').')',
            'page' => $roll ? self::mm($w).'mm '.self::mm($h).'mm' : 'A4', 'cols' => $roll ? 1 : (int) $p->cols, 'rows' => $roll ? 1 : (int) $p->rows,
            'w' => $w, 'h' => $h, 'top' => (float) $p->top_mm, 'left' => (float) $p->left_mm, 'gapx' => (float) $p->gapx_mm, 'gapy' => (float) $p->gapy_mm];
    }

    private static function mm(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
    }

    /** Every size the shop can print with: built-in first, then its saved custom sizes. */
    public static function layouts(int $shopId): array
    {
        return self::LAYOUTS + self::customLayouts($shopId);
    }

    /** Validates and saves a custom size. A4 sheets must fit the page; rolls are one label per page. */
    public static function savePreset(int $shopId, array $d, int $actor): int
    {
        $roll = $d['page'] === 'roll';
        $row = ['printer' => trim($d['printer']), 'name' => trim($d['name']), 'page' => $roll ? 'roll' : 'a4',
            'orientation' => $d['orientation'] === 'landscape' ? 'landscape' : 'portrait',
            'w_mm' => round((float) $d['w_mm'], 1), 'h_mm' => round((float) $d['h_mm'], 1),
            'cols' => $roll ? 1 : (int) ($d['cols'] ?? 1), 'rows' => $roll ? 1 : (int) ($d['rows'] ?? 1),
            'top_mm' => round((float) ($d['top_mm'] ?? 0), 1), 'left_mm' => round((float) ($d['left_mm'] ?? 0), 1),
            'gapx_mm' => $roll ? 0 : round((float) ($d['gapx_mm'] ?? 0), 1), 'gapy_mm' => $roll ? 0 : round((float) ($d['gapy_mm'] ?? 0), 1)];
        if (!$roll) {
            $l = self::layoutFrom((object) $row);
            $width = $l['left'] + $l['cols'] * $l['w'] + ($l['cols'] - 1) * $l['gapx'];
            $height = $l['top'] + $l['rows'] * $l['h'] + ($l['rows'] - 1) * $l['gapy'];
            if ($width > self::A4[0] + 0.05 || $height > self::A4[1] + 0.05) {
                throw \Illuminate\Validation\ValidationException::withMessages(['w_mm' => 'These labels do not fit on an A4 sheet ('.self::mm($width).' x '.self::mm($height).' mm of 210 x 297 mm).']);
            }
        }
        $key = ['ra_shop_id' => $shopId, 'printer' => $row['printer'], 'name' => $row['name']];
        $existing = DB::table('ra_label_presets')->where($key)->value('id');
        if ($existing) {
            DB::table('ra_label_presets')->where('id', $existing)->update($row + ['updated_at' => now()]);
            return (int) $existing;
        }
        if (DB::table('ra_label_presets')->where('ra_shop_id', $shopId)->count() >= 50) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'A shop can save up to 50 label sizes. Delete one first.']);
        }
        return (int) DB::table('ra_label_presets')->insertGetId($row + ['ra_shop_id' => $shopId, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** One sample product label and one sample repair label, for checking size, clipping and barcode at 100%. */
    public static function testLabels(): array
    {
        $p = 'SAMPLE-0001'; $r = 'RA-R1001';
        return [
            ['title' => 'Sample product label', 'line' => $p, 'price' => '£19.99', 'code' => $p, 'svg' => RaCode128::svg($p)],
            ['title' => 'Sample repair: Apple iPhone 13', 'line' => 'Sam · in 17 Dec', 'price' => null, 'code' => $r, 'svg' => RaCode128::svg($r)],
        ];
    }

    public static function search(int $shopId, string $q)
    {
        $q = trim($q);
        if ($q === '') return collect();
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        return DB::table('ra_products')->where('ra_shop_id', $shopId)
            ->where(fn ($w) => $w->where('sku', $q)->orWhere('barcode', $q)->orWhere('name', 'like', $like)->orWhere('sku', 'like', $like))
            ->orderBy('name')->limit(40)->get(['id', 'sku', 'barcode', 'name', 'price_pence', 'category']);
    }

    /**
     * Build the label list. $products maps product id to copies; $repairs is a list of repair ids.
     * Skips the first $skip positions so a part-used sheet can be finished.
     */
    public static function build(int $shopId, array $products, array $repairs, bool $showPrice, int $skip = 0): array
    {
        $labels = array_fill(0, max(0, min(64, $skip)), null);
        $rows = DB::table('ra_products')->where('ra_shop_id', $shopId)->whereIn('id', array_map('intval', array_keys($products)))->get()->keyBy('id');
        foreach ($products as $id => $copies) {
            $p = $rows[(int) $id] ?? null;
            if (!$p) continue;
            $code = trim((string) ($p->barcode ?: $p->sku));
            $label = ['title' => $p->name, 'line' => $p->sku, 'price' => $showPrice ? '£'.number_format($p->price_pence / 100, 2) : null,
                'code' => $code, 'svg' => RaCode128::encodable($code) ? RaCode128::svg($code) : null];
            for ($i = 0; $i < max(0, min(200, (int) $copies)); $i++) $labels[] = $label;
        }
        if ($repairs) {
            $reps = DB::table('ra_repairs as r')->join('ra_customers as c', 'c.id', '=', 'r.ra_customer_id')->where('r.ra_shop_id', $shopId)
                ->whereIn('r.id', array_map('intval', $repairs))->get(['r.id', 'r.device_brand', 'r.device_model', 'r.created_at', 'c.name']);
            foreach ($reps as $r) {
                $code = 'RA-R'.$r->id;
                // First name only: the label sits on a device that other customers can see.
                $first = trim(strtok((string) $r->name, ' ') ?: '');
                $labels[] = ['title' => trim($r->device_brand.' '.$r->device_model), 'line' => $first.' · in '.\Carbon\Carbon::parse($r->created_at)->setTimezone('Europe/London')->format('j M'),
                    'price' => null, 'code' => $code, 'svg' => RaCode128::svg($code)];
            }
        }
        abort_if(count($labels) > self::MAX_LABELS, 422, 'Print up to '.self::MAX_LABELS.' labels at a time.');
        return $labels;
    }
}
