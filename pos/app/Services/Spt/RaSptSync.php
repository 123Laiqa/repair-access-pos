<?php

namespace App\Services\Spt;

use App\Services\RaStockCount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Two-way sync between the POS and SPT for products the copy linked (owner, 18 Dec 2026: the POS is the main record and
 * every change reaches the POS, the Old dashboard and SPT's own admin and apps).
 *
 * Each run compares both sides with the values they last agreed on (ra_spt_sync_state):
 *   stock   one shared pool: sales and changes on either side both count (agreed + POS change + SPT change)
 *   name, SKU, shown, prices per price list
 *           a change on one side is copied to the other; if both changed, the POS wins (it is the main record)
 * Products linked with different values on each side are not merged automatically: they wait in "Needs a decision".
 * Stock changes in the POS go through RaStockCount (movements, holds and reservations respected). SPT writes go through
 * SPT's own API. Behind RA_SPT_SYNC_ENABLED and RA_SPT_WRITES_ENABLED, both off by default.
 */
class RaSptSync
{
    public function __construct(private RaSptDashboard $spt) {}

    public static function enabled(): bool
    {
        return RaSptDashboard::writesEnabled() && (bool) config('ra_spt.sync_enabled') && Schema::hasTable('ra_spt_sync_state');
    }

    private static function posState(int $shop, int $productId, array $lists): ?array
    {
        $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $productId)->first(['id', 'sku', 'name', 'is_active']);
        if (!$p) return null;
        $prices = [];
        foreach ($lists as $sptList => $localList) {
            $v = DB::table('ra_price_list_items')->where('price_list_id', $localList)->where('ra_product_id', $productId)->value('price_pence');
            $prices[$sptList] = $v === null ? null : (int) $v;
        }
        return ['stock' => (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_product_id', $productId)->sum('quantity'),
            'fields' => ['name' => (string) $p->name, 'sku' => (string) $p->sku, 'active' => (bool) $p->is_active], 'prices' => $prices];
    }

    private static function sptState(array $s, array $priceMap, array $lists): array
    {
        $prices = [];
        foreach ($lists as $sptList => $_) {
            $v = $priceMap[$s['_id']][$sptList]['web'] ?? $priceMap[$s['_id']][$sptList]['app'] ?? null;
            $prices[$sptList] = $v === null ? null : (int) round($v * 100);
        }
        return ['stock' => max(0, (int) ($s['stock'] ?? 0)), 'fields' => ['name' => (string) ($s['name'] ?? ''), 'sku' => (string) ($s['sku'] ?? ''), 'active' => ($s['isActive'] ?? true) !== false],
            'prices' => $prices, 'version' => is_string($s['updatedAt'] ?? null) ? $s['updatedAt'] : null];
    }

    /** Runs one sync for a shop. Returns counts. $dry: work out the changes, write nothing. */
    public function run(int $shop, ?int $actor = null, bool $dry = false): array
    {
        $c = ['checked' => 0, 'to_spt' => 0, 'to_pos' => 0, 'stock_moves' => 0, 'prices_to_spt' => 0, 'prices_to_pos' => 0, 'new_baselines' => 0, 'needs_decision' => 0, 'failed' => 0];
        // A dry run writes nothing, so it may run before the sync is switched on (to check what the first run would do).
        if (!($dry ? RaSptDashboard::configured() && Schema::hasTable('ra_spt_sync_state') : self::enabled())) return $c + ['skipped' => 'switched off'];
        $lock = Cache::lock("ra_spt_sync:$shop", 600);
        if (!$lock->get()) return $c + ['skipped' => 'already running'];
        try {
            $links = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'product')->pluck('local_id', 'source_id')->all();
            if (!$links) return $c;
            $lists = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'price_list')->pluck('local_id', 'source_id')->all();
            $productsJson = $this->spt->fresh('/products');
            $pricesJson = $this->spt->fresh('/product-prices');
            if ($productsJson === null || $pricesJson === null) throw new \RuntimeException('SPT did not answer');
            $spt = collect(RaSptDashboard::listFrom($productsJson))->filter(fn ($p) => is_array($p) && is_string($p['_id'] ?? null))->keyBy('_id')->all();
            $priceMap = RaSptDashboard::priceMap(RaSptDashboard::listFrom($pricesJson));
            $branch = (int) DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', true)->orderBy('id')->value('id');
            $actor ??= (int) DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->orderBy('id')->value('id');
            $appPrices = (bool) config('ra_spt.sync_app_prices');

            foreach ($links as $sptId => $productId) {
                if (!isset($spt[$sptId])) continue;
                $pos = self::posState($shop, (int) $productId, $lists);
                if (!$pos) continue;
                $c['checked']++;
                $now = self::sptState($spt[$sptId], $priceMap, $lists);
                $state = DB::table('ra_spt_sync_state')->where('ra_shop_id', $shop)->where('ra_product_id', $productId)->first();

                if (!$state || $state->status === 'review') {
                    $same = $pos['stock'] === $now['stock'] && $pos['fields'] == $now['fields'] && $pos['prices'] == $now['prices'];
                    if ($state && !$same) continue; // still waiting for a person
                    if (!$dry) DB::table('ra_spt_sync_state')->updateOrInsert(['ra_shop_id' => $shop, 'ra_product_id' => $productId], ['spt_id' => $sptId,
                        'stock' => $pos['stock'], 'fields' => json_encode($pos['fields']), 'prices' => json_encode($pos['prices']), 'spt_version' => $now['version'],
                        'status' => $same ? 'ok' : 'review', 'note' => $same ? null : 'POS and SPT differ: choose which to keep', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                    $same ? $c['new_baselines']++ : $c['needs_decision']++;
                    continue;
                }

                $was = ['stock' => (int) $state->stock, 'fields' => json_decode($state->fields, true), 'prices' => json_decode($state->prices, true)];
                $stock = max(0, $was['stock'] + ($pos['stock'] - $was['stock']) + ($now['stock'] - $was['stock']));
                $fields = [];
                foreach (['name', 'sku', 'active'] as $f) {
                    $posChanged = $pos['fields'][$f] !== ($was['fields'][$f] ?? null); $sptChanged = $now['fields'][$f] !== ($was['fields'][$f] ?? null);
                    $fields[$f] = $posChanged ? $pos['fields'][$f] : ($sptChanged ? $now['fields'][$f] : $pos['fields'][$f]);
                }
                $prices = [];
                foreach ($lists as $l => $_) {
                    $posChanged = ($pos['prices'][$l] ?? null) !== ($was['prices'][$l] ?? null); $sptChanged = ($now['prices'][$l] ?? null) !== ($was['prices'][$l] ?? null);
                    $prices[$l] = $posChanged ? ($pos['prices'][$l] ?? null) : ($sptChanged ? ($now['prices'][$l] ?? null) : ($pos['prices'][$l] ?? null));
                }

                $sptBody = [];
                if ($stock !== $now['stock']) $sptBody['stock'] = $stock;
                if ($fields['name'] !== $now['fields']['name']) $sptBody['name'] = $fields['name'];
                if ($fields['sku'] !== $now['fields']['sku']) $sptBody['sku'] = $fields['sku'];
                if ($fields['active'] !== $now['fields']['active']) $sptBody['isActive'] = $fields['active'];
                $sptPrices = array_filter($prices, fn ($v, $l) => $v !== null && $v !== ($now['prices'][$l] ?? null), ARRAY_FILTER_USE_BOTH);
                $posPrices = array_filter($prices, fn ($v, $l) => $v !== ($pos['prices'][$l] ?? null), ARRAY_FILTER_USE_BOTH);
                $posChange = $stock - $pos['stock'];
                $posFields = array_diff_assoc(array_map('strval', $fields), array_map('strval', $pos['fields']));
                if (!$sptBody && !$sptPrices && !$posPrices && !$posChange && !$posFields) continue;
                if ($dry) { $c['to_spt'] += $sptBody ? 1 : 0; $c['to_pos'] += ($posChange || $posFields) ? 1 : 0; $c['prices_to_spt'] += count($sptPrices); $c['prices_to_pos'] += count($posPrices); continue; }

                try {
                    // SPT first: if SPT refuses, nothing changes in the POS and the next run tries again.
                    if ($sptBody) {
                        $check = $this->spt->fresh("/products/$sptId");
                        $cur = is_array($check['data'] ?? null) ? $check['data'] : $check;
                        if (!is_array($cur) || ($cur['updatedAt'] ?? null) !== $now['version']) { $c['failed']++; continue; } // changed meanwhile: next run
                        if (!$this->spt->call('PUT', "/products/$sptId", $sptBody)->successful()) throw new \RuntimeException('product refused');
                        $c['to_spt']++;
                    }
                    foreach ($sptPrices as $l => $pence) {
                        foreach (array_merge(['web'], $appPrices ? ['app'] : []) as $ch) {
                            if (!$this->spt->call('POST', '/product-prices/set', ['itemId' => $sptId, 'itemType' => 'Product', 'priceListId' => $l, 'channel' => $ch, 'price' => round($pence / 100, 2)])->successful()) throw new \RuntimeException('price refused');
                        }
                        $c['prices_to_spt']++;
                    }
                    DB::transaction(function () use ($shop, $productId, $branch, $actor, $posChange, $posFields, $fields, $posPrices, $lists, $stock, $prices, $sptId, &$c) {
                        if ($posChange && $branch) {
                            RaStockCount::adjust($shop, $branch, $actor, ['product_id' => (int) $productId, 'change' => $posChange, 'reason' => 'spt_sync']);
                            $c['stock_moves']++;
                        }
                        if ($posFields) {
                            DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $productId)->update(['name' => mb_substr($fields['name'], 0, 180), 'sku' => mb_substr($fields['sku'], 0, 100), 'is_active' => $fields['active'], 'updated_at' => now()]);
                        }
                        foreach ($posPrices as $l => $pence) {
                            if ($pence === null) DB::table('ra_price_list_items')->where('price_list_id', $lists[$l])->where('ra_product_id', $productId)->delete();
                            else DB::table('ra_price_list_items')->updateOrInsert(['price_list_id' => $lists[$l], 'ra_product_id' => $productId], ['ra_shop_id' => $shop, 'price_pence' => $pence, 'updated_at' => now(), 'created_at' => now()]);
                            $c['prices_to_pos']++;
                        }
                        if ($posChange || $posFields) $c['to_pos']++;
                        DB::table('ra_spt_sync_state')->where('ra_shop_id', $shop)->where('ra_product_id', $productId)->update(['stock' => $stock, 'fields' => json_encode($fields),
                            'prices' => json_encode($prices), 'spt_version' => null, 'note' => null, 'synced_at' => now(), 'updated_at' => now()]);
                    });
                } catch (\Throwable $e) {
                    $c['failed']++;
                    if (!$e instanceof \Illuminate\Validation\ValidationException) Log::warning('SPT sync item failed', ['product' => $productId, 'reason' => mb_substr($e->getMessage(), 0, 80)]);
                    DB::table('ra_spt_sync_state')->where('ra_shop_id', $shop)->where('ra_product_id', $productId)->update(['note' => mb_substr('Last try failed: '.($e instanceof \Illuminate\Validation\ValidationException ? collect($e->errors())->flatten()->first() : 'SPT did not accept the change'), 0, 190), 'updated_at' => now()]);
                }
            }
            if (!$dry) {
                try { $c += $this->orders($shop, $branch); } catch (\Throwable $e) { Log::warning('SPT order import failed', ['reason' => mb_substr($e->getMessage(), 0, 80)]); }
                Cache::forever('ra_spt:v', (int) Cache::get('ra_spt:v', 1) + 1);
                if (array_sum(array_diff_key($c, ['checked' => 1])) > 0) DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor ?: null, 'action' => 'spt.sync', 'details' => json_encode($c), 'created_at' => now(), 'updated_at' => now()]);
            }
            return $c;
        } catch (\Throwable $e) {
            Log::warning('SPT sync failed', ['reason' => mb_substr($e->getMessage(), 0, 80)]);
            return $c + ['skipped' => 'SPT did not answer'];
        } finally {
            $lock->release();
        }
    }

    /**
     * Paid SPT app orders become POS sales (payment method "spt_app"), linked so each is recorded once. Stock is not
     * moved here: the order already lowered SPT's stock and the stock sync brings that into the POS. An order cancelled
     * in SPT after it was recorded marks its sale "spt_cancelled", which keeps it out of the sales totals.
     */
    public function orders(int $shop, int $branch): array
    {
        $c = ['orders_in' => 0, 'orders_cancelled' => 0];
        if (!$branch) return $c;
        $json = $this->spt->fresh('/orders');
        if ($json === null) return $c;
        $linked = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'order')->pluck('local_id', 'source_id')->all();
        $products = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'product')->pluck('local_id', 'source_id')->all();
        $customers = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'customer')->pluck('local_id', 'source_id')->all();
        foreach (RaSptDashboard::listFrom($json) as $o) {
            $id = is_array($o) && is_string($o['_id'] ?? null) && preg_match('/^[a-f0-9]{24}$/', $o['_id']) ? $o['_id'] : null;
            if (!$id) continue;
            if (isset($linked[$id])) {
                if (($o['orderStatus'] ?? '') === 'cancelled' && DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', $linked[$id])->where('status', 'completed')->update(['status' => 'spt_cancelled', 'updated_at' => now()])) $c['orders_cancelled']++;
                continue;
            }
            if (($o['paymentStatus'] ?? '') !== 'paid' || ($o['orderStatus'] ?? '') === 'cancelled') continue;
            $total = (int) round(max(0, (float) ($o['total'] ?? 0)) * 100);
            $when = null;
            foreach (['paidAt', 'createdAt'] as $k) if (is_string($o[$k] ?? null) && strtotime($o[$k])) { $when = \Illuminate\Support\Carbon::parse($o[$k])->utc(); break; }
            $when ??= now();
            $user = $o['user'] ?? null; $user = is_array($user) ? ($user['_id'] ?? null) : $user;
            DB::transaction(function () use ($shop, $branch, $o, $id, $total, $when, $user, $products, $customers, &$c) {
                if (DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'order')->where('source_id', $id)->lockForUpdate()->exists()) return;
                $vat = (int) round($total * 2000 / 12000);
                $sale = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_customer_id' => is_string($user) ? ($customers[$user] ?? null) : null,
                    'user_id' => null, 'subtotal_pence' => $total - $vat, 'vat_pence' => $vat, 'total_pence' => $total, 'paid_pence' => $total, 'change_pence' => 0, 'tendered_pence' => $total,
                    'payment_method' => 'spt_app', 'status' => 'completed', 'created_at' => $when, 'updated_at' => now()]);
                foreach ((array) ($o['items'] ?? []) as $it) {
                    $pid = is_array($it) && is_string($it['productId'] ?? null) ? ($products[$it['productId']] ?? null) : null;
                    if (!$pid) continue;
                    $p = DB::table('ra_products')->where('id', $pid)->first(['name', 'sku', 'vat_bps']);
                    $qty = max(1, (int) ($it['quantity'] ?? 1)); $unit = (int) round(max(0, (float) ($it['price'] ?? 0)) * 100); $line = $unit * $qty; $rate = (int) ($p->vat_bps ?? 2000);
                    DB::table('ra_sale_lines')->insert(['ra_sale_id' => $sale, 'ra_product_id' => $pid, 'product_name' => mb_substr((string) ($it['name'] ?? $p->name), 0, 180), 'sku' => mb_substr((string) $p->sku, 0, 100),
                        'quantity' => $qty, 'unit_pence' => $unit, 'line_pence' => $line, 'vat_bps' => $rate, 'vat_pence' => (int) round($line * $rate / (10000 + $rate)), 'created_at' => $when, 'updated_at' => now()]);
                }
                DB::table('ra_payments')->insert(['ra_sale_id' => $sale, 'method' => 'spt_app', 'amount_pence' => $total, 'created_at' => $when, 'updated_at' => now()]);
                DB::table('ra_switch_links')->insert(['ra_shop_id' => $shop, 'source_system' => RaSptImport::SOURCE, 'kind' => 'order', 'source_id' => $id, 'local_id' => $sale, 'created_at' => now(), 'updated_at' => now()]);
                $c['orders_in']++;
            });
        }
        return $c;
    }

    /** A person decides for a product that waits: keep the POS values or SPT's. The next run then copies them across. */
    public function decide(int $shop, int $productId, string $keep, int $actor): bool
    {
        $state = DB::table('ra_spt_sync_state')->where('ra_shop_id', $shop)->where('ra_product_id', $productId)->where('status', 'review')->first();
        if (!$state || !in_array($keep, ['pos', 'spt'], true)) return false;
        $lists = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'price_list')->pluck('local_id', 'source_id')->all();
        $pos = self::posState($shop, $productId, $lists);
        if (!$pos) return false;
        if ($keep === 'pos') {
            // Agreed = SPT's current values, so the POS values count as the change and go to SPT.
            $s = $this->spt->fresh("/products/{$state->spt_id}"); $s = is_array($s['data'] ?? null) ? $s['data'] : $s;
            $pj = $this->spt->fresh('/product-prices');
            if (!is_array($s) || $pj === null) return false;
            $base = self::sptState($s + ['_id' => $state->spt_id], RaSptDashboard::priceMap(RaSptDashboard::listFrom($pj)), $lists);
        } else {
            $base = $pos; // agreed = POS values, so SPT's values count as the change and come into the POS
        }
        DB::table('ra_spt_sync_state')->where('id', $state->id)->update(['stock' => $base['stock'], 'fields' => json_encode($base['fields']), 'prices' => json_encode($base['prices']),
            'status' => 'ok', 'note' => 'Decided: keep '.($keep === 'pos' ? 'POS' : 'SPT').' values', 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => 'spt.sync_decision', 'details' => json_encode(['product_id' => $productId, 'keep' => $keep]), 'created_at' => now(), 'updated_at' => now()]);
        return true;
    }
}
