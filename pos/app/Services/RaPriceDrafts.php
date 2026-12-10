<?php

namespace App\Services;

use App\Support\RaRepairServiceIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * 1210 / 1249: Super Admin price drafts applied to one shop's default (shop-wide) prices.
 *
 * A draft holds rows already matched to catalogue identities (normally handed over by the Super Admin agent; the
 * agent itself is not part of this code). Nothing is published when a draft is saved. Applying needs a shop, a
 * preview and its fingerprint; it changes only that shop's shop-wide prices and records old and new values.
 * Branch-level prices do not exist yet, so there is nothing per branch to keep or replace. Stock is never touched.
 */
final class RaPriceDrafts
{
    public const TYPES = ['repair', 'sale', 'buyback'];
    public const SALE_PRICES = ['retail' => 'price_pence', 'trade' => 'trade_price_pence', 'web' => 'website_price_pence', 'app' => 'app_price_pence'];
    private const STOCK_KEYS = ['quantity', 'qty', 'stock', 'on_hand', 'count', 'counted'];
    public const MAX_ROWS = 2000;

    public static function enabled(): bool
    {
        return (bool) config('ra_price_drafts.enabled') && Schema::hasTable('ra_price_drafts');
    }

    /** Validates and stores a draft. Returns its id. */
    public function create(array $payload, int $actor): int
    {
        $rows = $payload['rows'] ?? null;
        if (!is_array($rows) || $rows === [] || !array_is_list($rows)) throw ValidationException::withMessages(['rows' => 'The draft needs a list of rows.']);
        if (count($rows) > self::MAX_ROWS) throw ValidationException::withMessages(['rows' => 'A draft can hold at most '.self::MAX_ROWS.' rows.']);
        $clean = []; $problems = []; $stockIgnored = 0;
        foreach ($rows as $i => $row) {
            $n = $i + 1;
            if (!is_array($row)) { $problems[] = "Row $n is not an object."; continue; }
            if (array_intersect(array_map('strtolower', array_keys($row)), self::STOCK_KEYS)) $stockIgnored++;
            $type = $row['type'] ?? null;
            $price = $row['price_pence'] ?? null;
            if (!in_array($type, self::TYPES, true)) { $problems[] = "Row $n: type must be repair, sale or buyback."; continue; }
            if (!is_int($price) || $price < 1 || $price > 100_000_000) { $problems[] = "Row $n: price_pence must be a whole number of pence above 0."; continue; }
            $str = fn ($k, $max = 190) => is_string($row[$k] ?? null) && trim($row[$k]) !== '' ? mb_substr(trim($row[$k]), 0, $max) : null;
            $item = match ($type) {
                'repair' => ['brand' => $str('brand', 100), 'model' => $str('model', 130), 'repair' => $str('repair', 180)],
                'sale' => ['sku' => $str('sku', 120), 'price' => $row['price'] ?? 'retail'],
                'buyback' => ['model' => $str('model', 130), 'storage_gb' => isset($row['storage_gb']) ? (is_int($row['storage_gb']) ? $row['storage_gb'] : -1) : null,
                    'grade' => $str('grade', 40), 'condition' => $str('condition', 80)],
            };
            $missing = match ($type) {
                'repair' => !$item['model'] || !$item['repair'],
                'sale' => !$item['sku'] || !isset(self::SALE_PRICES[$item['price']]),
                'buyback' => !$item['model'] || !$item['grade'] || $item['storage_gb'] === -1,
            };
            if ($missing) { $problems[] = "Row $n: ".match ($type) {
                'repair' => 'repair rows need model and repair.',
                'sale' => 'sale rows need sku, and price must be retail, trade, web or app.',
                'buyback' => 'buyback rows need model and grade; storage_gb must be a whole number.',
            }; continue; }
            $clean[] = ['type' => $type, 'price_pence' => $price] + array_filter($item, fn ($v) => $v !== null);
        }
        if ($problems) throw ValidationException::withMessages(['rows' => array_slice($problems, 0, 20)]);
        $source = in_array($payload['source'] ?? null, ['agent', 'fixture', 'manual'], true) ? $payload['source'] : 'manual';
        return DB::table('ra_price_drafts')->insertGetId(['uuid' => (string) Str::uuid(), 'label' => mb_substr(trim((string) ($payload['label'] ?? '')), 0, 120) ?: null,
            'source' => $source, 'rows' => json_encode($clean, JSON_THROW_ON_ERROR), 'row_count' => count($clean), 'stock_rows_ignored' => $stockIgnored,
            'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Old → new for one shop. Each line names exactly one stored price. */
    public function preview(object $draft, int $shop, bool $lock = false): array
    {
        $lines = [];
        foreach (json_decode($draft->rows, true) as $i => $row) {
            $line = ['row' => $i + 1, 'type' => $row['type'], 'label' => $this->label($row), 'new' => (int) $row['price_pence'], 'old' => null,
                'status' => 'unmatched', 'note' => null, 'target' => null];
            $matches = $this->matches($row, $shop, $lock);
            if (count($matches) > 1) { $line['status'] = 'ambiguous'; $line['note'] = count($matches).' prices match. Add storage or condition to choose one.'; }
            elseif (count($matches) === 1) {
                [$table, $id, $column, $old, $cost] = $matches[0];
                $line['target'] = "$table:$id:$column";
                $line['old'] = $old === null ? null : (int) $old;
                $line['status'] = $line['old'] === $line['new'] ? 'same' : 'change';
                if ($old === null) $line['note'] = 'Not set before: the shop used its fallback price.';
                if ($cost !== null && (int) $cost > 0 && $line['new'] < (int) $cost && $row['type'] !== 'buyback') $line['note'] = 'Below the cost price (£'.number_format($cost / 100, 2).').';
            } else {
                $line['note'] = match ($row['type']) { 'repair' => 'No repair price for this model and repair in this shop.', 'sale' => 'No product with this SKU in this shop.', 'buyback' => 'No buyback price for this model and grade in this shop.' };
            }
            $lines[] = $line;
        }
        $fingerprint = hash('sha256', json_encode(array_map(fn ($l) => [$l['row'], $l['target'], $l['old'], $l['new'], $l['status']], $lines)));
        $counts = array_count_values(array_column($lines, 'status'));
        return ['lines' => $lines, 'fingerprint' => $fingerprint, 'counts' => $counts + ['change' => 0, 'same' => 0, 'unmatched' => 0, 'ambiguous' => 0],
            'branches' => DB::table('ra_branches')->where('ra_shop_id', $shop)->orderBy('name')->pluck('name')->all()];
    }

    /** Applies the previewed changes once. Returns the application id. */
    public function apply(object $draft, int $shop, string $fingerprint, int $actor): int
    {
        return DB::transaction(function () use ($draft, $shop, $fingerprint, $actor) {
            DB::table('ra_price_drafts')->where('id', $draft->id)->lockForUpdate()->first();
            if (DB::table('ra_price_draft_applications')->where('draft_id', $draft->id)->where('ra_shop_id', $shop)->exists()) {
                throw ValidationException::withMessages(['apply' => 'This draft was already applied to this shop.']);
            }
            $preview = $this->preview($draft, $shop, true);
            if (!hash_equals($preview['fingerprint'], $fingerprint)) {
                throw ValidationException::withMessages(['apply' => 'Prices changed since the preview. Check the new preview and apply again.']);
            }
            $changes = [];
            foreach ($preview['lines'] as $l) {
                if ($l['status'] !== 'change') continue;
                [$table, $id, $column] = explode(':', $l['target']);
                $n = DB::table($table)->where('ra_shop_id', $shop)->where('id', (int) $id)->where(fn ($q) => $l['old'] === null ? $q->whereNull($column) : $q->where($column, $l['old']))
                    ->update([$column => $l['new'], 'updated_at' => now()]);
                if ($n !== 1) throw ValidationException::withMessages(['apply' => 'Prices changed while applying. Nothing was changed.']);
                $changes[] = ['row' => $l['row'], 'type' => $l['type'], 'item' => $l['label'], 'target' => $l['target'], 'old' => $l['old'], 'new' => $l['new']];
            }
            $id = DB::table('ra_price_draft_applications')->insertGetId(['draft_id' => $draft->id, 'ra_shop_id' => $shop, 'applied_by' => $actor,
                'fingerprint' => $fingerprint, 'changes' => json_encode($changes, JSON_THROW_ON_ERROR), 'changed_count' => count($changes), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'catalogue.shop_prices_applied',
                'details' => json_encode(['draft_id' => $draft->id, 'application_id' => $id, 'changed' => count($changes)]), 'created_at' => now(), 'updated_at' => now()]);
            return $id;
        });
    }

    private function label(array $row): string
    {
        return match ($row['type']) {
            'repair' => trim(($row['brand'] ?? '').' '.$row['model']).' · '.$row['repair'],
            'sale' => $row['sku'].' · '.$row['price'].' price',
            'buyback' => $row['model'].(isset($row['storage_gb']) ? ' '.$row['storage_gb'].'GB' : '').' · '.$row['grade'].(isset($row['condition']) ? ' · '.$row['condition'] : ''),
        };
    }

    /** @return list<array{0:string,1:int,2:string,3:?int,4:?int}> table, id, column, old value, cost */
    private function matches(array $row, int $shop, bool $lock): array
    {
        $k = fn (string $v) => RaRepairServiceIdentity::key($v);
        if ($row['type'] === 'repair') {
            $q = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('model_key', $k($row['model']))->where('repair_key', $k($row['repair']));
            if (!empty($row['brand'])) $q->whereRaw('lower(device_brand) = ?', [$k($row['brand'])]);
            if ($lock) $q->lockForUpdate();
            return $q->get(['id', 'price_pence'])->map(fn ($r) => ['ra_repair_services', (int) $r->id, 'price_pence', $r->price_pence, null])->all();
        }
        if ($row['type'] === 'sale') {
            $column = self::SALE_PRICES[$row['price']];
            $q = DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $row['sku']);
            if ($lock) $q->lockForUpdate();
            return $q->get(['id', $column.' as v', 'cost_pence'])->map(fn ($r) => ['ra_products', (int) $r->id, $column, $r->v, $r->cost_pence])->all();
        }
        $q = DB::table('ra_sell_valuations as v')->join('ra_catalog_devices as d', function ($j) { $j->on('d.id', '=', 'v.device_id')->on('d.ra_shop_id', '=', 'v.ra_shop_id'); })
            ->where('v.ra_shop_id', $shop)->whereNull('v.junked_at')->whereRaw('lower(d.model) = ?', [$k($row['model'])])->whereRaw('lower(v.grade) = ?', [$k($row['grade'])]);
        if (array_key_exists('storage_gb', $row)) $q->where('v.storage_gb', $row['storage_gb']);
        if (!empty($row['condition'])) $q->whereRaw('lower(v.`condition`) = ?', [$k($row['condition'])]);
        if ($lock) $q->lockForUpdate();
        return $q->get(['v.id', 'v.offer_pence'])->map(fn ($r) => ['ra_sell_valuations', (int) $r->id, 'offer_pence', $r->offer_pence, null])->all();
    }
}
