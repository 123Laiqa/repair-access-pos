<?php

namespace App\Services;

use App\Http\Controllers\RaOperationsController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The accepted cart is server-priced once; provider callbacks cannot reprice it. */
class RaStripeCartSnapshot
{
    public static function json(array $value): string
    {
        $canonical = function (array $item) use (&$canonical): array {
            if (!array_is_list($item)) ksort($item);
            foreach ($item as $key => $child) if (is_array($child)) $item[$key] = $canonical($child);
            return $item;
        };
        return json_encode($canonical($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (!$condition) throw ValidationException::withMessages(['payment' => $message]);
    }

    public function capture(int $shopId, int $branchId, int $userId, ?int $customerId, array $items): array
    {
        $this->ensure(DB::transactionLevel() > 0, 'A payment quote requires a transaction.');
        $ids = array_column($items, 'product_id');
        $products = DB::table('ra_products')->where('ra_shop_id', $shopId)->whereIn('id', $ids)
            ->where('is_active', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $this->ensure($products->count() === count($ids), 'An item is unavailable in this shop.');
        // Trade POS: the card link charges the same list price the counter shows (customer list or counter default).
        if (RaPriceLists::available()) {
            $list = RaPriceLists::resolve($shopId, $customerId, null)['list'];
            if ($list) foreach (RaPriceLists::prices($shopId, $list, $products) as $id => $unit) $products[$id]->price_pence = $unit;
        }
        $priced =app(RaOperationsController::class)->priceStripeCart($shopId, $branchId, $items, $products, [], Phones\PhoneTill::own($shopId, $items));
        $lines = [];
        foreach ($priced['lines'] as $line) {
            $product = $line['product'];
            $this->ensure((int) $product->price_pence > 0, 'Each online item must have a positive saved price.');
            $lines[] = [
                'product_id' => (int) $product->id, 'name' => (string) $product->name,
                'sku' => (string) $product->sku, 'serialized' => (bool) $product->serialized,
                'quantity' => $line['qty'], 'serial' => $line['serial'],
                'unit_pence' => (int) $product->price_pence, 'gross_pence' => $line['line'],
                'vat_bps' => $line['rate'], 'vat_pence' => $line['vat'],
                'margin_pence' => $line['margin_pence'],
                'margin_evidence' => $line['margin_evidence'] ? $this->evidence($line['margin_evidence']) : null,
            ];
        }
        $snapshot = ['version' => 1, 'shop_id' => $shopId, 'branch_id' => $branchId,
            'user_id' => $userId, 'customer_id' => $customerId, 'currency' => 'gbp',
            'posting_token' => (string) Str::uuid(), 'tax_mode' => $priced['taxMode'],
            'tax_context' => $this->taxContext($shopId, $branchId),
            'gross_pence' => $priced['total'], 'vat_pence' => $priced['vat'], 'lines' => $lines];
        $this->ensure($snapshot['gross_pence'] >= 50 && $snapshot['gross_pence'] <= 99999999,
            'Online card payments must be between £0.50 and £999,999.99.');
        if (array_filter($lines, fn ($line) => $line['margin_evidence'] !== null)) {
            $buyer = $customerId ? DB::table('ra_customers')->where('ra_shop_id', $shopId)->where('id', $customerId)->first() : null;
            $shop = DB::table('ra_shops')->where('id', $shopId)->first();
            $branch = DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $branchId)->first();
            $vat = trim((string) DB::table('ra_branch_tax_settings')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)->value('vat_number'))
                ?: trim((string) DB::table('ra_tax_settings')->where('ra_shop_id', $shopId)->value('vat_number'));
            $this->ensure($buyer && trim((string) $buyer->name) !== '' && trim((string) ($buyer->address ?? '')) !== ''
                && trim((string) ($shop->name ?? '')) !== '' && trim((string) ($branch->address ?? '')) !== '' && $vat !== '',
                'Complete the customer name/address and seller address/VAT details before starting a margin payment.');
        }
        return $snapshot;
    }

    private function evidence(object $evidence): array
    {
        return [
            'id' => (int) $evidence->id, 'supplier_type' => $evidence->supplier_type,
            'purchase_reference' => $evidence->purchase_reference, 'purchase_date' => $evidence->purchase_date,
            'purchase_pence' => (int) $evidence->purchase_pence,
            'proposed_sale_pence' => $evidence->proposed_sale_pence === null ? null : (int) $evidence->proposed_sale_pence,
            'resale_source_evidence_id' => $evidence->resale_source_evidence_id === null ? null : (int) $evidence->resale_source_evidence_id,
            'resale_return_line_id' => $evidence->resale_return_line_id === null ? null : (int) $evidence->resale_return_line_id,
            'ra_catalog_buy_intake_id' => $evidence->ra_catalog_buy_intake_id === null ? null : (int) $evidence->ra_catalog_buy_intake_id,
        ];
    }

    private function taxContext(int $shopId, int $branchId, bool $lock = false): array
    {
        // Shop then branch ordering agrees with tax administration. A change to
        // legal-entity treatment needs review; catalogue VAT rates stay frozen.
        $shop = DB::table('ra_tax_settings')->where('ra_shop_id', $shopId)->when($lock, fn ($q) => $q->sharedLock())->first();
        $branch = DB::table('ra_branch_tax_settings')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
            ->when($lock, fn ($q) => $q->sharedLock())->first();
        return ['shop_status' => $shop->vat_registration_status ?? null, 'shop_vat_number' => $shop->vat_number ?? null,
            'margin_enabled' => $shop ? (bool) $shop->margin_scheme_enabled : null,
            'branch_status' => $branch->vat_registration_status ?? null, 'branch_treatment' => $branch->tax_treatment ?? null,
            'branch_vat_number' => $branch->vat_number ?? null];
    }

    public function read(object $attempt): array
    {
        try {
            $snapshot = json_decode($attempt->cart_snapshot, true, 512, JSON_THROW_ON_ERROR);
            $validHash = is_array($snapshot) && is_string($attempt->snapshot_sha256 ?? null)
                && hash_equals($attempt->snapshot_sha256, hash('sha256', self::json($snapshot)));
        } catch (\Throwable $e) { $validHash = false; $snapshot = []; }
        $this->ensure($validHash, 'The accepted payment quote cannot be verified. Stock remains held for owner review.');
        $rules = [
            'version' => 'required|integer|in:1', 'shop_id' => 'required|integer|min:1',
            'branch_id' => 'required|integer|min:1', 'user_id' => 'required|integer|min:1',
            'customer_id' => 'present|nullable|integer|min:1', 'posting_token' => 'required|uuid',
            'currency' => 'required|in:gbp', 'tax_mode' => 'required|in:legacy,unregistered,standard,margin_enabled',
            'tax_context' => 'required|array',
            'gross_pence' => 'required|integer|min:50|max:99999999', 'vat_pence' => 'required|integer|min:0',
            'lines' => 'required|array|min:1|max:20', 'lines.*.product_id' => 'required|integer|min:1|distinct:strict',
            'lines.*.name' => 'required|string|max:180', 'lines.*.sku' => 'required|string|max:100',
            'lines.*.serialized' => 'required|boolean', 'lines.*.quantity' => 'required|integer|min:1|max:100',
            'lines.*.serial' => 'present|string|max:120', 'lines.*.unit_pence' => 'required|integer|min:1|max:99999999',
            'lines.*.gross_pence' => 'required|integer|min:1|max:99999999', 'lines.*.vat_bps' => 'required|integer|min:0|max:65535',
            'lines.*.vat_pence' => 'required|integer|min:0', 'lines.*.margin_pence' => 'required|integer|min:0',
            'lines.*.margin_evidence' => 'present|nullable|array',
        ];
        $this->ensure(!Validator::make($snapshot, $rules)->fails(), 'The saved payment quote has invalid fields. Owner review is required.');
        foreach (['version','shop_id','branch_id','user_id','gross_pence','vat_pence'] as $key) {
            $this->ensure(is_int($snapshot[$key]), 'The saved payment quote has invalid amounts or scope.');
        }
        $this->ensure($snapshot['shop_id'] === (int) $attempt->ra_shop_id && $snapshot['branch_id'] === (int) $attempt->ra_branch_id
            && $snapshot['user_id'] === (int) $attempt->user_id && $snapshot['currency'] === $attempt->currency
            && $snapshot['gross_pence'] === (int) $attempt->amount_pence
            && $snapshot['gross_pence'] === array_sum(array_column($snapshot['lines'], 'gross_pence'))
            && $snapshot['vat_pence'] === array_sum(array_column($snapshot['lines'], 'vat_pence')),
            'The saved payment quote does not match this payment attempt.');
        foreach ($snapshot['lines'] as $line) {
            foreach (['product_id','quantity','unit_pence','gross_pence','vat_bps','vat_pence','margin_pence'] as $key) {
                $this->ensure(is_int($line[$key]), 'The saved item contains a non-integer value.');
            }
            $this->ensure(is_bool($line['serialized']) && $line['gross_pence'] === $line['quantity'] * $line['unit_pence']
                && $line['vat_pence'] <= $line['gross_pence']
                && ($line['serialized'] ? $line['quantity'] === 1 && $line['serial'] !== '' : $line['serial'] === ''),
                'The saved quantities, serial or money do not reconcile.');
            $margin = $line['margin_evidence'];
            if ($margin !== null) {
                $this->ensure($line['serialized'] && $snapshot['tax_mode'] === 'margin_enabled'
                    && is_int($margin['id'] ?? null) && $margin['id'] > 0
                    && is_int($margin['purchase_pence'] ?? null) && $margin['purchase_pence'] > 0
                    && $line['margin_pence'] === max(0, $line['gross_pence'] - $margin['purchase_pence'])
                    && $line['vat_bps'] === 0 && $line['vat_pence'] === intdiv($line['margin_pence'] + 3, 6),
                    'The saved margin quote cannot be verified.');
            } else {
                $rate = $line['vat_bps'];
                $this->ensure($line['margin_pence'] === 0 && ($snapshot['tax_mode'] !== 'unregistered' || $rate === 0)
                    && $line['vat_pence'] === intdiv($line['gross_pence'] * $rate + intdiv(10000 + $rate, 2), 10000 + $rate),
                    'The saved item VAT does not reconcile.');
            }
        }
        return $snapshot;
    }

    /** Called only after the posting transaction has locked all products in ID order. */
    public function postingLines(object $attempt, Collection $products): array
    {
        $snapshot = $this->read($attempt);
        $this->ensure(self::json($snapshot['tax_context']) === self::json($this->taxContext($snapshot['shop_id'], $snapshot['branch_id'], true)),
            'The legal-entity VAT treatment changed after payment started. Review the accepted quote before posting.');
        $reservations = DB::table('ra_stripe_stock_reservations')->where('ra_stripe_payment_attempt_id', $attempt->id)
            ->orderBy('ra_product_id')->lockForUpdate()->get();
        $this->assertReservations($attempt, $snapshot, $reservations);
        // Product locks exclude stock writers. This uncommitted state lets the
        // existing margin-resale checks ignore exactly our own hold. Any failure
        // rolls it back to reserved; no externally visible unprotected interval.
        DB::table('ra_stripe_stock_reservations')->whereIn('id', $reservations->pluck('id'))
            ->update(['status' => 'consuming', 'updated_at' => now()]);
        $lines = [];
        foreach ($snapshot['lines'] as $item) {
            $product = $products->get($item['product_id']);
            $this->ensure($product && (bool) $product->serialized === $item['serialized'], 'A paid item changed its serial-tracking identity.');
            $product->name = $item['name']; $product->sku = $item['sku'];
            $product->price_pence = $item['unit_pence']; $product->vat_bps = $item['vat_bps'];
            $evidence = null;
            if ($item['margin_evidence'] !== null) {
                $evidence = DB::table('ra_margin_evidence')->where('id', $item['margin_evidence']['id'])
                    ->where('ra_shop_id', $snapshot['shop_id'])->where('ra_branch_id', $snapshot['branch_id'])
                    ->where('ra_product_id', $item['product_id'])->where('serial', $item['serial'])
                    ->where('eligibility_status', 'tax_approved')->whereNull('ra_sale_line_id')->lockForUpdate()->first();
                $this->ensure($evidence && self::json($this->evidence($evidence)) === self::json($item['margin_evidence']),
                    'The accepted margin acquisition evidence changed or was consumed.');
                app(RaMarginResaleEvidence::class)->assertSaleCandidate($evidence, $snapshot['shop_id'], $snapshot['branch_id'], $item['product_id'], $item['serial']);
            }
            $lines[] = ['product' => $product, 'qty' => $item['quantity'], 'line' => $item['gross_pence'],
                'vat' => $item['vat_pence'], 'rate' => $item['vat_bps'], 'serial' => $item['serial'],
                'margin_evidence' => $evidence, 'margin_pence' => $item['margin_pence']];
        }
        return ['lines' => $lines, 'total' => $snapshot['gross_pence'], 'vat' => $snapshot['vat_pence'], 'taxMode' => $snapshot['tax_mode']];
    }

    public function assertReservations(object $attempt, array $snapshot, Collection $reservations): void
    {
        $this->ensure($reservations->count() === count($snapshot['lines']), 'The original stock hold is incomplete.');
        $byProduct = $reservations->keyBy('ra_product_id');
        $this->ensure($byProduct->count() === $reservations->count(), 'A stock hold repeats a product.');
        foreach ($snapshot['lines'] as $item) {
            $held = $byProduct->get($item['product_id']);
            $this->ensure($held && (int) $held->ra_stripe_payment_attempt_id === (int) $attempt->id
                && (int) $held->ra_shop_id === $snapshot['shop_id'] && (int) $held->ra_branch_id === $snapshot['branch_id']
                && $held->status === 'reserved' && (int) $held->quantity === $item['quantity']
                && (string) $held->serial === $item['serial'], 'The held stock does not match the accepted quote.');
        }
    }
}
