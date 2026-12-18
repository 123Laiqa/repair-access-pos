<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Trade website batch 2: trade accounts, trade prices and pay-on-account orders.
 *
 * Builds on the existing approved trade buyers (ra_trade_buyer_accounts): a signed-in website account applies,
 * the owner or a manager approves it in POS with a price list, minimum order and pay-on-account choice.
 * Approved accounts see their list's prices ex VAT with quantity breaks and can place an order that waits in
 * POS. POS prices include VAT at each product's rate; trade prices are the same prices with that VAT taken out.
 * Nothing is charged and no stock moves until staff accept the order and sell it at the counter.
 */
final class RaTradeWebsite
{
    public const LINES = ['part', 'accessory', 'device'];

    public static function accountsEnabled(): bool
    {
        return (bool) config('ra_trade_website.enabled') && (bool) config('ra_trade_website.accounts_enabled')
            && Schema::hasColumn('ra_trade_buyer_accounts', 'company_name') && Schema::hasTable('ra_trade_web_orders');
    }

    public static function partsEnabled(): bool
    {
        return (bool) config('ra_trade_website.enabled') && (bool) config('ra_trade_website.parts_section_enabled');
    }

    public static function buyer(int $shop, int $accountId): ?object
    {
        return DB::table('ra_trade_buyer_accounts')->where('ra_shop_id', $shop)->where('storefront_account_id', $accountId)->first();
    }

    /** What the website may show the signed-in account about its trade status. No internal ids or notes. */
    public static function present(?object $buyer): array
    {
        if (!$buyer) return ['status' => 'none'];
        $status = $buyer->status === 'revoked' ? 'suspended' : $buyer->status;
        return ['status' => $status, 'company' => $buyer->company_name, 'vatNumber' => $buyer->vat_number,
            'payOnAccount' => $status === 'approved' && (bool) $buyer->pay_on_account,
            'minOrderExVat' => $status === 'approved' ? ((int) $buyer->min_order_pence) / 100 : null];
    }

    /** A new or repeated application. An approved or suspended account cannot re-apply from the website. */
    public function apply(int $shop, object $account, array $d): object
    {
        $existing = self::buyer($shop, (int) $account->id);
        if ($existing && in_array($existing->status, ['approved', 'revoked'], true)) {
            throw ValidationException::withMessages(['company_name' => $existing->status === 'approved'
                ? 'This account already has trade prices.' : 'Please contact the shop about this trade account.']);
        }
        $row = ['company_name' => trim($d['company_name']), 'company_number' => ($d['company_number'] ?? null) ?: null,
            'vat_number' => ($d['vat_number'] ?? null) ? strtoupper(preg_replace('/\s+/', '', $d['vat_number'])) : null,
            'contact_name' => trim($d['contact_name']), 'phone' => ($d['phone'] ?? null) ?: null, 'address' => ($d['address'] ?? null) ?: null,
            'note' => ($d['note'] ?? null) ?: null, 'status' => 'pending', 'updated_at' => now()];
        if ($existing) {
            DB::table('ra_trade_buyer_accounts')->where('id', $existing->id)->update($row);
            return self::buyer($shop, (int) $account->id);
        }
        DB::table('ra_trade_buyer_accounts')->insert($row + ['ra_shop_id' => $shop, 'storefront_account_id' => $account->id, 'created_at' => now()]);
        self::audit(null, $shop, 'trade_website.applied', ['account' => $account->id]);
        return self::buyer($shop, (int) $account->id);
    }

    /** Owner or manager decision. Approval needs an active price list of the same shop. */
    public function review(int $shop, int $buyerId, string $decision, array $d, int $actor): object
    {
        $buyer = DB::table('ra_trade_buyer_accounts')->where('ra_shop_id', $shop)->where('id', $buyerId)->first();
        abort_unless($buyer, 404);
        $change = ['reviewed_at' => now(), 'approved_by' => $actor, 'review_note' => ($d['review_note'] ?? null) ?: null, 'updated_at' => now()];
        if ($decision === 'approve') {
            $list = RaPriceLists::find($shop, (int) ($d['price_list_id'] ?? 0));
            if (!$list) throw ValidationException::withMessages(['price_list_id' => 'Choose an active price list of this shop.']);
            $change += ['status' => 'approved', 'price_list_id' => $list->id, 'pay_on_account' => (bool) ($d['pay_on_account'] ?? false),
                'min_order_pence' => (int) round(((float) ($d['min_order'] ?? 0)) * 100)];
        } else {
            $change += ['status' => $decision === 'reject' ? 'rejected' : 'revoked'];
        }
        DB::table('ra_trade_buyer_accounts')->where('id', $buyer->id)->update($change);
        self::audit($actor, $shop, 'trade_website.'.$decision, ['buyer' => $buyer->id]);
        return DB::table('ra_trade_buyer_accounts')->find($buyer->id);
    }

    private static function approved(int $shop, ?object $buyer): object
    {
        abort_unless($buyer && $buyer->status === 'approved' && (int) $buyer->ra_shop_id === $shop, 403);
        $list = RaPriceLists::find($shop, $buyer->price_list_id ? (int) $buyer->price_list_id : null);
        abort_unless($list, 403, 'This trade account has no active price list.');
        return $list;
    }

    /** Products a trade buyer may order: active, published on the website, in a line the shop sells. */
    public static function approvedList(int $shop, ?object $buyer): object
    {
        return self::approved($shop, $buyer);
    }

    private static function products(int $shop, ?array $ids = null)
    {
        $q = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->where('publish_website', 1);
        if ($ids !== null) $q->whereIn('id', $ids);
        $rows = $q->orderBy('name')->limit(2000)->get();
        $lines = RaTradeLines::linesFor($shop, $rows);
        $enabled = RaTradeLines::enabled($shop);
        return $rows->filter(function ($p) use ($lines, $enabled) {
            $line = $lines[$p->id] ?? null;
            return $line !== null && ($enabled[$line] ?? false);
        })->each(fn ($p) => $p->line = $lines[$p->id])->keyBy('id');
    }

    public static function breaks(int $shop, object $list)
    {
        return Schema::hasTable('ra_price_list_breaks')
            ? DB::table('ra_price_list_breaks')->where('ra_shop_id', $shop)->where('price_list_id', $list->id)->orderBy('min_qty')->get()
            : collect();
    }

    public static function exVat(int $gross, int $vatBps): int
    {
        return (int) round($gross * 10000 / (10000 + $vatBps));
    }

    /** Unit price incl. VAT after the largest quantity break that applies. */
    public static function unitAt(int $gross, $breaks, int $qty): int
    {
        $bps = 0;
        foreach ($breaks as $b) if ($qty >= (int) $b->min_qty) $bps = (int) $b->discount_bps;
        return $bps ? (int) round($gross * (10000 - $bps) / 10000) : $gross;
    }

    /** Trade price list for the signed-in approved account. */
    public function prices(int $shop, ?object $buyer): array
    {
        $list = self::approved($shop, $buyer);
        $breaks = self::breaks($shop, $list);
        $products = self::products($shop);
        $gross = RaPriceLists::prices($shop, $list, $products);
        $items = [];
        foreach ($products as $p) {
            $unit = (int) $gross[$p->id];
            $vat = (int) $p->vat_bps;
            $items[] = ['id' => 'stock-'.$p->id, 'name' => $p->name, 'sku' => (string) ($p->sku ?? ''), 'line' => $p->line, 'vatBps' => $vat,
                'unitExVat' => self::exVat($unit, $vat) / 100,
                'breaks' => $breaks->map(fn ($b) => ['minQty' => (int) $b->min_qty, 'unitExVat' => self::exVat(self::unitAt($unit, $breaks, (int) $b->min_qty), $vat) / 100])->values()->all()];
        }
        return ['pricesExVat' => true, 'minOrderExVat' => ((int) $buyer->min_order_pence) / 100, 'payOnAccount' => (bool) $buyer->pay_on_account, 'items' => $items];
    }

    /** A pay-on-account order. Checks stock at the website branch; holds and charges nothing. */
    public function order(int $shop, int $branch, ?object $buyer, array $d): object
    {
        $list = self::approved($shop, $buyer);
        if (!$buyer->pay_on_account) throw ValidationException::withMessages(['payment' => 'This trade account cannot pay on account. Please contact the shop.']);
        $want = [];
        foreach ($d['items'] as $i => $item) {
            if (!preg_match('/^stock-([1-9][0-9]{0,17})$/D', (string) $item['id'], $m)) throw ValidationException::withMessages(["items.$i.id" => 'Unknown product.']);
            $want[(int) $m[1]] = ($want[(int) $m[1]] ?? 0) + (int) $item['quantity'];
        }
        $products = self::products($shop, array_keys($want))->keyBy('id');
        foreach ($want as $id => $qty) {
            if (!$products->has($id)) throw ValidationException::withMessages(['items' => 'One of these products is no longer available.']);
        }
        return DB::transaction(function () use ($shop, $branch, $buyer, $list, $want, $products, $d) {
            $stock = DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->whereIn('ra_product_id', array_keys($want))
                ->lockForUpdate()->pluck('quantity', 'ra_product_id');
            $gross = RaPriceLists::prices($shop, $list, $products->values());
            $breaks = self::breaks($shop, $list);
            $lines = [];
            $sub = $vatTotal = 0;
            foreach ($want as $id => $qty) {
                $p = $products->get($id);
                if ((int) ($stock[$id] ?? 0) < $qty) throw ValidationException::withMessages(['items' => 'Only '.max(0, (int) ($stock[$id] ?? 0)).' of '.$p->name.' in stock.']);
                $unitGross = self::unitAt((int) $gross[$id], $breaks, $qty);
                $unitEx = self::exVat($unitGross, (int) $p->vat_bps);
                $lineEx = $unitEx * $qty;
                $lineVat = (int) round($lineEx * (int) $p->vat_bps / 10000);
                $lines[] = ['ra_shop_id' => $shop, 'ra_product_id' => $id, 'name' => $p->name, 'quantity' => $qty,
                    'unit_ex_vat_pence' => $unitEx, 'line_ex_vat_pence' => $lineEx, 'vat_bps' => (int) $p->vat_bps, 'line_vat_pence' => $lineVat,
                    'created_at' => now(), 'updated_at' => now()];
                $sub += $lineEx;
                $vatTotal += $lineVat;
            }
            if ($sub < (int) $buyer->min_order_pence) {
                throw ValidationException::withMessages(['items' => 'The minimum trade order is £'.number_format($buyer->min_order_pence / 100, 2).' before VAT.']);
            }
            $id = DB::table('ra_trade_web_orders')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'trade_buyer_id' => $buyer->id,
                'storefront_account_id' => $buyer->storefront_account_id, 'reference' => 'TW'.strtoupper(Str::random(8)),
                'po_reference' => ($d['po_reference'] ?? null) ?: null, 'status' => 'new', 'payment' => 'on_account',
                'price_list_id' => $list->id, 'price_list_name' => $list->name, 'company_name' => $buyer->company_name, 'vat_number' => $buyer->vat_number,
                'note' => ($d['note'] ?? null) ?: null, 'subtotal_ex_vat_pence' => $sub, 'vat_pence' => $vatTotal, 'total_pence' => $sub + $vatTotal,
                'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_trade_web_order_lines')->insert(array_map(fn ($l) => $l + ['ra_trade_web_order_id' => $id], $lines));
            self::audit(null, $shop, 'trade_website.order', ['order' => $id]);
            return DB::table('ra_trade_web_orders')->find($id);
        });
    }

    /** Parts for the website catalogue: same shape as accessories, channel "parts". */
    public static function partItems(int $shop, array $branches): array
    {
        if (!self::partsEnabled()) return [];
        $products = self::products($shop)->filter(fn ($p) => $p->line === 'part');
        if ($products->isEmpty()) return [];
        $stock = DB::table('ra_stocks')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('ra_product_id', $products->keys())
            ->get(['ra_product_id', 'ra_branch_id', 'quantity'])->groupBy('ra_product_id');
        $links = Schema::hasTable('ra_accessory_model_links')
            ? DB::table('ra_accessory_model_links as l')->join('ra_catalog_devices as m', 'm.id', '=', 'l.device_id')->where('l.ra_shop_id', $shop)
                ->where('m.ra_shop_id', $shop)->whereIn('l.product_id', $products->keys())->get(['l.product_id', 'm.id', 'm.model'])->groupBy('product_id')
            : collect();
        $items = [];
        foreach ($products as $p) {
            $branchStock = [];
            foreach ($stock->get($p->id, collect()) as $s) $branchStock[(int) $s->ra_branch_id] = max(0, (int) $s->quantity);
            if (!$branchStock || !max($branchStock)) continue;
            $fits = $links->get($p->id, collect());
            $items[] = ['id' => 'stock-'.$p->id, 'channel' => 'parts', 'name' => $p->name, 'cat' => $p->category ?: 'Parts',
                'price' => ((int) ($p->website_price_pence ?? $p->price_pence)) / 100, 'stock' => max($branchStock), 'branchStock' => (object) $branchStock,
                'models' => $fits->pluck('model')->values(), 'modelIds' => $fits->pluck('id')->map(fn ($i) => (int) $i)->values(), 'universal' => $fits->isEmpty()];
        }
        return $items;
    }

    public function decideOrder(int $shop, int $orderId, string $decision, int $actor): object
    {
        $o = DB::table('ra_trade_web_orders')->where('ra_shop_id', $shop)->where('id', $orderId)->first();
        abort_unless($o, 404);
        abort_unless($o->status === 'new', 409, 'This order was already handled.');
        DB::table('ra_trade_web_orders')->where('id', $o->id)->update(['status' => $decision === 'accept' ? 'accepted' : 'cancelled',
            'reviewed_by' => $actor, 'reviewed_at' => now(), 'updated_at' => now()]);
        self::audit($actor, $shop, 'trade_website.order_'.$decision, ['order' => $o->id]);
        return DB::table('ra_trade_web_orders')->find($o->id);
    }

    private static function audit(?int $actor, int $shop, string $action, array $details): void
    {
        if (Schema::hasTable('ra_audit_logs')) {
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
                'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
