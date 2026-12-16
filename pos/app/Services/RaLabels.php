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
    ];
    public const MAX_LABELS = 650;

    public static function available(): bool
    {
        return (bool) config('ra_website_widget.labels_enabled');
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
