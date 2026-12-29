<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Captures customer documents at posting time; there is no update or backfill path. */
class RaRetailDocuments
{
    private function encode(array $snapshot): string
    {
        $canonical = function (array $value) use (&$canonical): array {
            if (!array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as $key => $child) {
                if (is_array($child)) {
                    $value[$key] = $canonical($child);
                }
            }
            return $value;
        };
        return json_encode($canonical($snapshot), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function read(string $table, string $key, int $shopId, int $id): ?array
    {
        $row = DB::table($table)->where('ra_shop_id', $shopId)->where($key, $id)->first();
        if (!$row) {
            return null;
        }
        try {
            $snapshot = json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            abort(409, 'The saved customer document needs an integrity review.');
        }
        abort_unless(is_array($snapshot) && ($snapshot['version'] ?? null) === 1, 409,
            'The saved customer document version is not supported.');
        // MySQL normalizes JSON whitespace and object-key order on storage.
        // Hash the canonical decoded value, never the database's JSON formatting.
        abort_unless(hash_equals($row->snapshot_sha256, hash('sha256', $this->encode($snapshot))), 409,
            'The saved customer document needs an integrity review.');
        $credit = $table === 'ra_retail_credit_documents';
        abort_unless(($snapshot['kind'] ?? null) === ($credit ? 'credit' : 'sale')
            && ($snapshot['source'] ?? null) === 'issued_snapshot'
            && ($snapshot['shop_id'] ?? null) === (int) $row->ra_shop_id
            && ($snapshot['branch_id'] ?? null) === (int) $row->ra_branch_id
            && ($snapshot['sale_id'] ?? null) === (int) $row->ra_sale_id
            && (!$credit || (($snapshot['credit_id'] ?? null) === (int) $row->ra_credit_note_id
                && ($snapshot['status'] ?? null) === $row->status)), 409,
            'The saved customer document is linked to inconsistent transaction records.');
        $this->validateDisplayData($snapshot, $credit);
        return $snapshot;
    }

    private function validateDisplayData(array $snapshot, bool $credit): void
    {
        // Integrity hashes bind bytes; a versioned shape check also makes a
        // malformed but correctly hashed import fail as a review, not a 500.
        $rules = ['document_number'=>'required|string','issued_at'=>'required|string','currency'=>'in:GBP',
            'has_margin'=>'required|boolean','seller'=>'required|array','buyer'=>'required|array','totals'=>'required|array'];
        foreach (['name','branch_name','address'] as $key) $rules['seller.'.$key]='present|string';
        $rules['seller.address_recorded']='required|boolean';
        $rules['seller.vat_status']='present|string';
        foreach (['phone','vat_number'] as $key) $rules['seller.'.$key]='present|nullable|string';
        foreach (['name','address'] as $key) $rules['buyer.'.$key]='present|nullable|string';
        $rules['buyer.customer_id']='present|nullable|integer|min:1';
        foreach (['gross_pence','recorded_vat_pence'] as $key) $rules['totals.'.$key]='required|integer|min:0';
        foreach (['customer_vat_pence','customer_net_pence'] as $key) {
            $rules['totals.'.$key]=$credit ? 'present|nullable|integer|min:0' : 'required|integer|min:0';
        }
        $items = $credit ? 'returned_items' : 'lines';
        $rules[$items]='required|array|min:1';
        $rules[$items.'.*.sale_line_id']='required|integer|min:1|distinct';
        foreach (['description','sku'] as $key) $rules[$items.'.*.'.$key]='present|string';
        foreach (['serial','stockbook_number'] as $key) $rules[$items.'.*.'.$key]='present|nullable|string';
        $rules[$items.'.*.margin']='required|boolean';
        foreach (['quantity','unit_pence','gross_pence','vat_bps','recorded_vat_pence','customer_vat_pence'] as $key) {
            $rules[$items.'.*.'.$key]='required|integer|min:'.($key==='quantity' ? '1' : '0');
        }
        if ($credit) {
            foreach (['title','status','presentation','original_sale_number','original_sale_date','original_sale_source','reason','method'] as $key) {
                $rules[$key]='present|string';
            }
            foreach (['return_id','refund_id'] as $key) $rules[$key]='required|integer|min:1';
            $rules['whole_return']='required|boolean';
            $rules['review_reasons']='present|array'; $rules['review_reasons.*']='string';
            $rules['totals.vat_rates']='present|array';
            foreach (['rate_bps','vat_pence'] as $key) $rules['totals.vat_rates.*.'.$key]='required|integer|min:0';
            $rules[$items.'.*.return_line_id']='required|integer|min:1|distinct';
            $rules[$items.'.*.return_quantity']='required|integer|min:1';
            foreach (['return_gross_pence','return_vat_pence'] as $key) $rules[$items.'.*.'.$key]='required|integer|min:0';
            if (array_key_exists('item_allocation_version', $snapshot)) {
                $rules['item_allocation_version']='required|integer|in:1';
                foreach (['credited_gross_pence','credited_vat_pence','credited_customer_vat_pence','credited_customer_net_pence'] as $key) {
                    $rules[$items.'.*.'.$key]='required|integer|min:0';
                }
                foreach (['gross_pence','net_pence'] as $key) $rules['totals.vat_rates.*.'.$key]='required|integer|min:0';
            }
        } else {
            $rules['payment']='required|array'; $rules['payment.method']='required|string';
            foreach (['paid_pence','tendered_pence','change_pence'] as $key) $rules['payment.'.$key]='required|integer|min:0';
            if (is_array($snapshot['payment'] ?? null) && array_key_exists('version', $snapshot['payment'])) {
                $rules['payment.version']='required|integer|in:2';
                $rules['payment.method']='required|in:split_recorded';
                $rules['payment.account_id']='required|integer|min:1';
                $rules['payment.balance_due_pence']='required|integer|min:0';
                $rules['payment.tenders']='present|array|max:10';
                $rules['payment.tenders.*.payment_id']='required|integer|min:1|distinct';
                $rules['payment.tenders.*.method']='required|in:cash,card_recorded,bank_transfer_recorded';
                foreach (['amount_pence','received_pence','change_pence'] as $key) {
                    $rules['payment.tenders.*.'.$key]='required|integer|min:'.($key==='change_pence' ? '0' : '1');
                }
                $rules['payment.tenders.*.reference']='present|nullable|string|max:160';
            }
        }
        abort_unless(Validator::make($snapshot,$rules)->passes(),409,
            'The saved customer document format needs an integrity review.');
        abort_if(!$credit && $snapshot['payment']['method'] === 'split_recorded'
            && ($snapshot['payment']['version'] ?? null) !== 2, 409,
            'The saved payment account document version needs an integrity review.');
        if (!$credit && array_key_exists('version', $snapshot['payment'])) {
            $payment = $snapshot['payment'];
            foreach (['version','account_id','paid_pence','tendered_pence','change_pence','balance_due_pence'] as $key) {
                abort_unless(is_int($payment[$key]), 409, 'The saved initial payment amounts need an integrity review.');
            }
            abort_unless(array_is_list($payment['tenders']), 409, 'The saved initial tender list needs an integrity review.');
            $paid = $received = $change = 0;
            foreach ($payment['tenders'] as $tender) {
                foreach (['payment_id','amount_pence','received_pence','change_pence'] as $key) {
                    abort_unless(is_int($tender[$key]), 409, 'The saved initial tender amounts need an integrity review.');
                }
                abort_unless($tender['received_pence'] === $tender['amount_pence'] + $tender['change_pence']
                    && ($tender['method'] === 'cash' || $tender['change_pence'] === 0), 409,
                    'The saved initial tender and change amounts do not reconcile.');
                $paid += $tender['amount_pence']; $received += $tender['received_pence']; $change += $tender['change_pence'];
            }
            abort_unless($payment['version'] === 2 && $paid === $payment['paid_pence']
                && $received === $payment['tendered_pence'] && $change === $payment['change_pence']
                && $payment['paid_pence'] + $payment['balance_due_pence'] === $snapshot['totals']['gross_pence'],
                409, 'The saved initial payments and balance differ from the issued sale total.');
        }
        if ($credit && isset($snapshot['item_allocation_version'])) {
            $gross = $vat = $customerVat = 0;
            $expectedRates = []; $hasMargin = false; $hasStandard = false;
            foreach ($snapshot['returned_items'] as $item) {
                abort_unless($item['credited_gross_pence'] > 0 && $item['credited_gross_pence'] <= $item['return_gross_pence']
                    && $item['return_quantity'] <= $item['quantity'] && $item['return_gross_pence'] <= $item['gross_pence']
                    && $item['return_vat_pence'] <= $item['recorded_vat_pence']
                    && $item['credited_vat_pence'] <= min($item['return_vat_pence'], $item['credited_gross_pence'])
                    && $item['credited_customer_vat_pence'] === ($item['margin'] ? 0 : $item['credited_vat_pence'])
                    && $item['credited_customer_net_pence'] + $item['credited_customer_vat_pence'] === $item['credited_gross_pence'],
                    409, 'The saved credit item amounts need an integrity review.');
                $gross += $item['credited_gross_pence']; $vat += $item['credited_vat_pence'];
                $customerVat += $item['credited_customer_vat_pence'];
                if ($item['margin']) {
                    $hasMargin = true;
                } else {
                    $hasStandard = true; $rate = $item['vat_bps'];
                    $expectedRates[$rate] = ['rate_bps'=>$rate,
                        'gross_pence'=>($expectedRates[$rate]['gross_pence'] ?? 0) + $item['credited_gross_pence'],
                        'net_pence'=>($expectedRates[$rate]['net_pence'] ?? 0) + $item['credited_customer_net_pence'],
                        'vat_pence'=>($expectedRates[$rate]['vat_pence'] ?? 0) + $item['credited_customer_vat_pence']];
                }
            }
            abort_unless($gross === $snapshot['totals']['gross_pence'] && $vat === $snapshot['totals']['recorded_vat_pence']
                && $snapshot['has_margin'] === $hasMargin
                && $snapshot['totals']['customer_vat_pence'] === ($hasStandard ? $customerVat : null)
                && $snapshot['totals']['customer_net_pence'] === ($hasStandard ? $gross - $customerVat : null),
                409, 'The saved credit totals differ from its item breakdown.');
            $actualRates = [];
            foreach ($snapshot['totals']['vat_rates'] as $rate) {
                abort_unless(is_int($rate['rate_bps']) && !isset($actualRates[$rate['rate_bps']]), 409,
                    'The saved credit repeats or misidentifies a VAT rate.');
                $actualRates[$rate['rate_bps']] = ['rate_bps'=>$rate['rate_bps'], 'gross_pence'=>$rate['gross_pence'],
                    'net_pence'=>$rate['net_pence'], 'vat_pence'=>$rate['vat_pence']];
            }
            ksort($expectedRates, SORT_NUMERIC); ksort($actualRates, SORT_NUMERIC);
            abort_unless($actualRates === $expectedRates, 409, 'The saved VAT breakdown differs from the credited items.');
        }
    }

    private function save(string $table, array $keys, array $snapshot, array $extra = []): void
    {
        $json = $this->encode($snapshot);
        DB::table($table)->insert(array_merge($keys, $extra, [
            'snapshot' => $json, 'snapshot_sha256' => hash('sha256', $json),
            'issued_at' => $snapshot['issued_at'], 'created_at' => now(),
        ]));
    }

    private function saleData(int $shopId, int $saleId, bool $constructing = false): array
    {
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shopId)->where('id', $saleId)->first();
        abort_unless($sale, 404);
        $shop = DB::table('ra_shops')->where('id', $shopId)->first();
        $branch = DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $sale->ra_branch_id)->first();
        abort_unless($shop && $branch, 409, 'The sale supplier details cannot be verified.');
        $tax = DB::table('ra_tax_settings')->where('ra_shop_id', $shopId)->first();
        $branchTax = DB::table('ra_branch_tax_settings')->where('ra_shop_id', $shopId)
            ->where('ra_branch_id', $sale->ra_branch_id)->first();
        $buyer = $sale->ra_customer_id
            ? DB::table('ra_customers')->where('ra_shop_id', $shopId)->where('id', $sale->ra_customer_id)->first()
            : null;
        $postings = DB::table('ra_margin_sale_postings')->where('ra_shop_id', $shopId)
            ->where('ra_sale_id', $saleId)->get()->keyBy('ra_sale_line_id');
        $lines = DB::table('ra_sale_lines as l')->leftJoin('ra_serial_units as u', 'u.id', '=', 'l.ra_serial_unit_id')
            ->where('l.ra_sale_id', $saleId)->orderBy('l.id')->select('l.*', 'u.serial')->get();
        $items = [];
        foreach ($lines as $line) {
            $margin = $postings->get($line->id);
            if ($margin) {
                abort_unless((int) $margin->sale_pence === (int) $line->line_pence
                    && (int) $margin->vat_pence === (int) $line->vat_pence
                    && (int) $margin->ra_branch_id === (int) $sale->ra_branch_id
                    && (int) $line->quantity === 1 && $line->ra_serial_unit_id, 409,
                    'The recorded margin sale must reconcile before a customer document is issued.');
            }
            $items[] = [
                'sale_line_id' => (int) $line->id, 'product_id' => (int) $line->ra_product_id,
                'description' => $line->product_name, 'sku' => $line->sku,
                'quantity' => (int) $line->quantity, 'unit_pence' => (int) $line->unit_pence,
                'gross_pence' => (int) $line->line_pence, 'vat_bps' => (int) $line->vat_bps,
                'recorded_vat_pence' => (int) $line->vat_pence,
                'customer_vat_pence' => $margin ? 0 : (int) $line->vat_pence,
                'margin' => (bool) $margin,
                'serial' => $margin ? $margin->serial : $line->serial,
                // The serial-unit primary key is an existing sequential item identifier.
                // It remains the same through a return and subsequent resale.
                'stockbook_number' => $line->ra_serial_unit_id ? (string) $line->ra_serial_unit_id : null,
            ];
        }
        abort_unless(array_sum(array_column($items, 'gross_pence')) === (int) $sale->total_pence
            && array_sum(array_column($items, 'recorded_vat_pence')) === (int) $sale->vat_pence, 409,
            'The recorded sale totals must reconcile before a customer document is issued.');
        $customerVat = array_sum(array_column($items, 'customer_vat_pence'));
        $address = implode(', ', array_values(array_unique(array_filter([
            trim((string) $branch->address), trim((string) $branch->city), trim((string) $branch->postcode),
        ], fn ($value) => $value !== ''))));
        $payment = [
            'method' => $sale->payment_method, 'paid_pence' => (int) $sale->paid_pence,
            'tendered_pence' => (int) $sale->tendered_pence, 'change_pence' => (int) $sale->change_pence,
        ];
        if ($sale->payment_method === 'split_recorded') {
            $payment = app(RaRetailTenderService::class)->initialForDocument($shopId, $saleId, $constructing);
            abort_unless($payment, 409, 'The original payment account must reconcile before its sale document is issued.');
        }
        return [
            'version' => 1, 'kind' => 'sale', 'source' => 'legacy_current_records',
            'document_number' => 'RA-'.str_pad((string) $saleId, 6, '0', STR_PAD_LEFT),
            'issued_at' => $sale->created_at, 'sale_id' => $saleId,
            'shop_id' => $shopId, 'branch_id' => (int) $sale->ra_branch_id, 'currency' => 'GBP',
            'has_margin' => $postings->isNotEmpty(),
            'seller' => [
                'name' => $shop->name, 'branch_name' => $branch->name, 'address' => $address,
                'address_recorded' => trim((string) $branch->address) !== '',
                'phone' => $branch->phone,
                'vat_number' => trim((string) ($branchTax->vat_number ?? ''))
                    ?: (trim((string) ($tax->vat_number ?? '')) ?: null),
                'vat_status' => $branchTax->vat_registration_status ?? $tax->vat_registration_status ?? 'pending_review',
            ],
            'buyer' => [
                'customer_id' => $buyer ? (int) $buyer->id : null,
                'name' => $buyer ? $buyer->name : null,
                'address' => $buyer ? (trim((string) ($buyer->address ?? '')) ?: null) : null,
            ],
            'lines' => $items,
            'totals' => [
                'gross_pence' => (int) $sale->total_pence, 'recorded_vat_pence' => (int) $sale->vat_pence,
                'customer_vat_pence' => $customerVat,
                'customer_net_pence' => (int) $sale->total_pence - $customerVat,
            ],
            'payment' => $payment,
        ];
    }

    private function missingInvoiceDetails(array $sale): array
    {
        $missing = [];
        foreach ([
            'seller name' => $sale['seller']['name'],
            'seller address' => $sale['seller']['address_recorded'] ? $sale['seller']['address'] : null,
            'shop VAT registration number' => $sale['seller']['vat_number'],
            'customer name' => $sale['buyer']['name'], 'customer address' => $sale['buyer']['address'],
        ] as $label => $value) {
            if (trim((string) $value) === '') {
                $missing[] = $label;
            }
        }
        return $missing;
    }

    public function recordSale(int $shopId, int $saleId, ?array $exchange = null): void
    {
        if ($this->read('ra_retail_sale_documents', 'ra_sale_id', $shopId, $saleId)) {
            return;
        }
        $snapshot = $this->saleData($shopId, $saleId, true);
        if ($exchange !== null) $snapshot['payment']['exchange'] = $exchange;
        if ($snapshot['has_margin'] && ($missing = $this->missingInvoiceDetails($snapshot))) {
            throw ValidationException::withMessages([
                'customer_id' => 'A margin sale needs '.implode(', ', $missing)
                    .'. Complete the customer, branch and VAT settings, then retry checkout.',
            ]);
        }
        $snapshot['source'] = 'issued_snapshot';
        if (($snapshot['payment']['version'] ?? null) === 2) $this->validateDisplayData($snapshot, false);
        $this->save('ra_retail_sale_documents', [
            'ra_shop_id' => $shopId, 'ra_branch_id' => $snapshot['branch_id'], 'ra_sale_id' => $saleId,
        ], $snapshot);
    }

    public function saleForDisplay(int $shopId, int $saleId): array
    {
        return $this->read('ra_retail_sale_documents', 'ra_sale_id', $shopId, $saleId)
            ?? $this->saleData($shopId, $saleId);
    }

    private function creditData(int $shopId, int $creditId): array
    {
        $note = DB::table('ra_credit_notes')->where('ra_shop_id', $shopId)->where('id', $creditId)->first();
        abort_unless($note, 404);
        $refund = DB::table('ra_sale_refunds')->where('ra_shop_id', $shopId)->where('id', $note->ra_sale_refund_id)->first();
        $return = DB::table('ra_sale_returns')->where('ra_shop_id', $shopId)->where('id', $note->ra_sale_return_id)->first();
        abort_unless($refund && $return && $refund->status === 'completed'
            && (int) $refund->ra_sale_id === (int) $note->ra_sale_id
            && (int) $refund->ra_sale_return_id === (int) $note->ra_sale_return_id
            && (int) $refund->ra_branch_id === (int) $note->ra_branch_id
            && (int) $return->ra_sale_id === (int) $note->ra_sale_id
            && (int) $return->ra_branch_id === (int) $note->ra_branch_id
            && (int) $refund->amount_pence === (int) $note->total_pence
            && (int) $note->net_pence + (int) $note->vat_pence === (int) $note->total_pence, 409,
            'The refund and credit-note records must reconcile before a customer document is issued.');
        $sale = $this->saleForDisplay($shopId, (int) $note->ra_sale_id);
        abort_unless($sale['branch_id'] === (int) $note->ra_branch_id, 409, 'The original sale branch does not match.');
        $originalLines = collect($sale['lines'])->keyBy('sale_line_id');
        $returnLines = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $return->id)->orderBy('id')->get();
        $items = [];
        foreach ($returnLines as $line) {
            $original = $originalLines->get((int) $line->ra_sale_line_id);
            abort_unless($original && (int) $line->quantity > 0
                && (int) $line->quantity <= $original['quantity']
                && (int) $line->amount_pence <= $original['gross_pence']
                && (int) $line->vat_pence <= $original['recorded_vat_pence'], 409,
                'The returned items do not match the original receipt.');
            $items[] = array_merge($original, [
                'return_line_id' => (int) $line->id, 'return_quantity' => (int) $line->quantity,
                'return_gross_pence' => (int) $line->amount_pence,
                'return_vat_pence' => (int) $line->vat_pence,
            ]);
        }
        $gross = array_sum(array_column($items, 'return_gross_pence'));
        $vat = array_sum(array_column($items, 'return_vat_pence'));
        abort_unless($items && $gross > 0 && (int) $note->total_pence <= $gross
            && (int) $note->vat_pence <= $vat, 409, 'The credit exceeds the recorded return.');
        $allocations = app(RaRefundItemAllocations::class)->completed($return, $refund);
        if ($allocations) {
            $creditedItems = [];
            foreach ($items as $item) {
                if (!isset($allocations[$item['return_line_id']])) continue;
                $allocation = $allocations[$item['return_line_id']];
                $customerItemVat = $item['margin'] ? 0 : (int) $allocation->vat_pence;
                $creditedItems[] = array_merge($item, [
                    'credited_gross_pence' => (int) $allocation->amount_pence,
                    'credited_vat_pence' => (int) $allocation->vat_pence,
                    'credited_customer_vat_pence' => $customerItemVat,
                    'credited_customer_net_pence' => (int) $allocation->amount_pence - $customerItemVat,
                ]);
            }
            abort_unless(count($creditedItems) === count($allocations), 409, 'A credited item is missing from the original return.');
            $items = $creditedItems;
        }
        $marginCount = count(array_filter($items, fn ($item) => $item['margin']));
        $marginOnly = $marginCount === count($items);
        $rates = array_unique(array_column($items, 'vat_bps'));
        $singleStandardRate = $marginCount === 0 && count($rates) === 1;
        // One note for the entire return has an unambiguous line allocation.
        // A final installment must never display VAT belonging to earlier notes.
        $wholeReturn = (int) $note->total_pence === $gross && (int) $note->vat_pence === $vat
            && DB::table('ra_credit_notes')->where('ra_sale_return_id', $return->id)->count() === 1;
        $customerVat = null;
        $vatRates = [];
        $presentation = 'requires_allocation_review';
        if ($allocations && !$marginOnly) {
            $presentation = $singleStandardRate ? 'standard_single_rate' : ($wholeReturn ? 'whole_return' : 'allocated_items');
            $customerVat = 0;
            foreach ($items as $item) {
                if ($item['margin']) continue;
                $customerVat += $item['credited_customer_vat_pence'];
                $rate = $item['vat_bps'];
                $vatRates[$rate] = [
                    'rate_bps' => $rate,
                    'gross_pence' => ($vatRates[$rate]['gross_pence'] ?? 0) + $item['credited_gross_pence'],
                    'net_pence' => ($vatRates[$rate]['net_pence'] ?? 0) + $item['credited_customer_net_pence'],
                    'vat_pence' => ($vatRates[$rate]['vat_pence'] ?? 0) + $item['credited_customer_vat_pence'],
                ];
            }
            ksort($vatRates, SORT_NUMERIC);
            $vatRates = array_values($vatRates);
        } elseif ($marginOnly) {
            $presentation = 'margin_total_only';
        } elseif ($singleStandardRate) {
            $presentation = 'standard_single_rate';
            $customerVat = (int) $note->vat_pence;
            $vatRates[] = ['rate_bps' => (int) reset($rates), 'vat_pence' => $customerVat];
        } elseif ($wholeReturn) {
            $presentation = 'whole_return';
            $customerVat = 0;
            foreach ($items as $item) {
                if (!$item['margin']) {
                    $customerVat += $item['return_vat_pence'];
                    $rate = $item['vat_bps'];
                    $vatRates[$rate] = [
                        'rate_bps' => $rate,
                        'vat_pence' => ($vatRates[$rate]['vat_pence'] ?? 0) + $item['return_vat_pence'],
                    ];
                }
            }
            $vatRates = array_values($vatRates);
        }
        $reviewReasons = [];
        if ($presentation === 'requires_allocation_review') {
            $reviewReasons[] = 'The return contains more than one tax treatment and this refund has no recorded allocation to individual items.';
        } elseif (!$allocations && !$wholeReturn && count($items) > 1) {
            $reviewReasons[] = 'This partial refund has no recorded credited amount for each returned item; itemized credit details require review.';
        }
        if ($sale['source'] !== 'issued_snapshot') {
            $reviewReasons[] = 'The original sale has no saved identity snapshot; original invoice details require review.';
        }
        if ($missing = $this->missingInvoiceDetails($sale)) {
            $reviewReasons[] = 'Original invoice details are incomplete: '.implode(', ', $missing).'.';
        }
        $document = [
            'version' => 1, 'kind' => 'credit', 'source' => 'legacy_current_records',
            'status' => $reviewReasons ? 'requires_review' : 'ready',
            'title' => $reviewReasons ? 'Refund confirmation' : 'Credit note',
            'presentation' => $presentation, 'review_reasons' => $reviewReasons,
            'document_number' => 'CN-'.str_pad((string) $creditId, 6, '0', STR_PAD_LEFT),
            'issued_at' => $note->issued_at, 'credit_id' => $creditId,
            'sale_id' => (int) $note->ra_sale_id, 'return_id' => (int) $return->id,
            'refund_id' => (int) $refund->id, 'shop_id' => $shopId,
            'branch_id' => (int) $note->ra_branch_id, 'currency' => 'GBP',
            'original_sale_number' => $sale['document_number'], 'original_sale_date' => $sale['issued_at'],
            'original_sale_source' => $sale['source'], 'seller' => $sale['seller'], 'buyer' => $sale['buyer'],
            'reason' => $return->reason, 'method' => $refund->method,
            'has_margin' => $marginCount > 0, 'returned_items' => $items,
            'whole_return' => $wholeReturn,
            'totals' => [
                'gross_pence' => (int) $note->total_pence, 'recorded_vat_pence' => (int) $note->vat_pence,
                'customer_vat_pence' => $customerVat,
                'customer_net_pence' => $customerVat === null ? null : (int) $note->total_pence - $customerVat,
                'vat_rates' => $vatRates,
            ],
        ];
        if ($allocations) $document['item_allocation_version'] = 1;
        return $document;
    }

    public function recordCredit(int $shopId, int $creditId): void
    {
        if ($this->read('ra_retail_credit_documents', 'ra_credit_note_id', $shopId, $creditId)) {
            return;
        }
        $snapshot = $this->creditData($shopId, $creditId);
        $snapshot['source'] = 'issued_snapshot';
        $this->save('ra_retail_credit_documents', [
            'ra_shop_id' => $shopId, 'ra_branch_id' => $snapshot['branch_id'],
            'ra_sale_id' => $snapshot['sale_id'], 'ra_credit_note_id' => $creditId,
        ], $snapshot, ['status' => $snapshot['status']]);
    }

    public function creditForDisplay(int $shopId, int $creditId): array
    {
        return $this->read('ra_retail_credit_documents', 'ra_credit_note_id', $shopId, $creditId)
            ?? $this->creditData($shopId, $creditId);
    }
}
