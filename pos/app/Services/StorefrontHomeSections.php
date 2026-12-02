<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class StorefrontHomeSections
{
    public const FEATURE = 'website-merchandising';
    public const SECTIONS = [
        'trending' => ['name' => 'Trending right now', 'limit' => 5],
        'more_than_phones' => ['name' => 'More than just phones', 'limit' => 4],
    ];

    public static function eligibleType(string $section, string $deviceType): bool
    {
        $type = str_replace(['_', '-'], ' ', $deviceType);
        return $section !== 'more_than_phones' ||
            !preg_match('/\b(?:(?:smart|cell|mobile)\s*)?phones?\b|\b(?:mobiles?|handsets?)\b/i', $type);
    }

    public static function candidates(int $shop): Builder
    {
        return DB::table('ra_products as p')
            ->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')
            ->join('ra_catalog_categories as c', 'c.id', '=', 'd.category_id')
            ->join('ra_catalog_devices as m', 'm.id', '=', 'd.device_id')
            ->join('ra_device_brands as b', 'b.id', '=', 'm.device_brand_id')
            ->join('ra_device_types as t', 't.id', '=', 'm.device_type_id')
            ->whereColumn('b.device_type_id', 't.id')
            ->where('p.ra_shop_id', $shop)->where('d.ra_shop_id', $shop)->where('c.ra_shop_id', $shop)
            ->where('m.ra_shop_id', $shop)->where('b.ra_shop_id', $shop)->where('t.ra_shop_id', $shop)
            ->where('c.active', true)->where('m.active', true)->where('p.is_active', true)
            ->where('p.publish_website', true)->where('d.channel', 'buy')
            ->select('p.id', 'p.name', 'p.sku', 't.name as device_type');
    }

    public static function states(int $shop): array
    {
        $rows = DB::table('ra_website_home_sections')->where('ra_shop_id', $shop)->get()->keyBy('section');
        $sections = [];
        foreach (self::SECTIONS as $key => $definition) {
            $row = $rows->get($key);
            $sections[$key] = $definition + [
                'manual' => (bool) ($row->manual ?? false),
                'ids' => $row ? json_decode($row->product_ids, true, 512, JSON_THROW_ON_ERROR) : [],
                'revision' => (int) ($row->revision ?? 0),
            ];
        }
        return $sections;
    }

    /** null preserves the existing automatic list; [] is an intentionally empty manual selection. */
    public static function publicSections(int $shop, array $items): array
    {
        $sections = array_fill_keys(array_keys(self::SECTIONS), null);
        if (!Schema::hasTable('ra_website_home_sections') || !RaShopFeatures::allows($shop, self::FEATURE)) {
            return $sections;
        }
        $states = self::states($shop);
        $selected = array_merge(...array_column($states, 'ids'));
        $eligibleTypes = $selected
            ? self::candidates($shop)->whereIn('p.id', $selected)->pluck('t.name', 'p.id')
            : collect();
        $stock = [];
        foreach ($items as $item) {
            if ($item['channel'] === 'buy' && ($item['stock'] ?? 0) > 0) {
                $stock[$item['id']] = $item;
            }
        }
        foreach ($states as $section => $state) {
            if (!$state['manual']) {
                continue;
            }
            $sections[$section] = [];
            foreach ($state['ids'] as $id) {
                $key = 'stock-'.$id;
                if (isset($stock[$key], $eligibleTypes[$id]) && self::eligibleType($section, $eligibleTypes[$id])) {
                    $sections[$section][] = $key;
                }
            }
        }
        return $sections;
    }

    public static function change(int $shop, string $section, array $input): void
    {
        DB::transaction(function () use ($shop, $section, $input) {
            // The plan/feature writer locks the same shop. Serialize the first insert as well as edits.
            $shopRow = DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['status']);
            abort_unless($shopRow && $shopRow->status === 'approved' && RaShopFeatures::allows($shop, self::FEATURE), 403);
            $state = self::states($shop)[$section];
            if ($state['revision'] !== (int) $input['revision']) {
                throw ValidationException::withMessages(['section' => 'This section changed. Review its current order and try again.']);
            }
            $ids = $state['ids'];
            $manual = $state['manual'];
            $action = $input['action'];
            $id = (int) ($input['product'] ?? 0);
            if ($action === 'mode') {
                $manual = $input['mode'] === 'manual';
            } elseif ($action === 'add') {
                $product = self::candidates($shop)->where('p.id', $id)->first();
                if (!$product || !self::eligibleType($section, $product->device_type)) {
                    throw ValidationException::withMessages(['product' => 'Choose an eligible website product for this section.']);
                }
                if (!in_array($id, $ids, true)) {
                    if (count($ids) >= $state['limit']) {
                        throw ValidationException::withMessages(['product' => 'This section is full. Remove a selection first.']);
                    }
                    $ids[] = $id;
                }
                $manual = true;
            } else {
                $position = array_search($id, $ids, true);
                if ($position === false) {
                    throw ValidationException::withMessages(['product' => 'This product is no longer selected.']);
                }
                array_splice($ids, $position, 1);
                if ($action === 'move') {
                    $destination = (int) $input['position'] - 1;
                    if ($destination > count($ids)) {
                        throw ValidationException::withMessages(['position' => 'Choose a position within the current selection.']);
                    }
                    array_splice($ids, $destination, 0, [$id]);
                }
            }
            if ($state['ids'] === $ids && $state['manual'] === $manual) {
                return;
            }
            DB::table('ra_website_home_sections')->upsert([[
                'ra_shop_id' => $shop, 'section' => $section, 'manual' => $manual,
                'product_ids' => json_encode($ids, JSON_THROW_ON_ERROR), 'revision' => $state['revision'] + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]], ['ra_shop_id', 'section'], ['manual', 'product_ids', 'revision', 'updated_at']);
        }, 3);
    }
}
