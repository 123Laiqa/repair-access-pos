<?php

namespace App\Services;

use App\Models\RaShop;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Links real, separately recorded transactions; never applies credit or pays a refund. */
final class RaRetailExchangeService
{
    private function ensure(bool $condition, string $message): void
    {
        if (!$condition) {
            throw ValidationException::withMessages(['original_return_id' => $message]);
        }
    }

    private function transaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Exchange posting requires the checkout transaction.');
        }
    }

    private function shop(Request $request, bool $manage = true): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, $manage ? ['owner', 'manager'] : ['owner', 'manager', 'cashier'], true), 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists(), 403);
        if ($manage) {
            abort_unless(config('ra_financial.actions_enabled', false), 403, 'Financial actions are currently disabled.');
        }
        return $shop;
    }

    private function branch(Request $request, int $shopId, int $branchId, bool $lock, bool $active = true): object
    {
        $branch = DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('id', $branchId)
            ->when($active, fn ($query) => $query->where('is_active', true)->whereNull('deleted_at'))
            ->when($lock, fn ($query) => $query->sharedLock())->first();
        abort_unless($branch, 403, 'Branch access is unavailable.');
        if ($request->user()->ra_role !== 'owner') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
                ->where('user_id', $request->user()->id)->when($lock, fn ($query) => $query->sharedLock())->first(['id']),
                403, 'Branch access denied.');
        }
        return $branch;
    }

    private function context(Request $request, int $shopId, int $returnId, bool $lock): array
    {
        $reference = DB::table('ra_sale_returns')->where('ra_shop_id', $shopId)->where('id', $returnId)
            ->first(['ra_sale_id']);
        abort_unless($reference, 404);
        // Checkout already holds its product locks. Lock the original sale and
        // return before stock writes and the cash mutex. Every state proof below
        // uses a current read if this is a posting transaction, even under RR.
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shopId)->where('id', $reference->ra_sale_id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($sale, 404);
        $return = DB::table('ra_sale_returns')->where('ra_shop_id', $shopId)->where('id', $returnId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($return, 404);
        $branch = $this->branch($request, $shopId, (int) $sale->ra_branch_id, $lock);
        $this->ensure($sale->status === 'completed' && in_array($return->status, ['approved', 'completed'], true)
            && (int) $return->ra_sale_id === (int) $sale->id
            && (int) $return->ra_branch_id === (int) $sale->ra_branch_id,
            'The original completed sale and approved return must match.');
        // The original sale/return locks serialize this return. Do not lock a
        // missing link row: InnoDB gap locks would deadlock unrelated inserts.
        // A stale RR advisory read is resolved by the unique constraints below.
        $this->ensure(!DB::table('ra_retail_exchanges')->where('ra_sale_return_id', $returnId)->first(['id']),
            'This return already has a linked replacement sale. Open its exchange confirmation.');
        $this->ensure(!DB::table('ra_sale_voids')->where('ra_shop_id', $shopId)->where('ra_sale_id', $sale->id)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->when($lock, fn ($query) => $query->lockForUpdate())->first(['id']),
            'Ask the owner to withdraw the active void request before starting a replacement sale.');

        $returnLines = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $returnId)->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $saleLines = DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        $checks = DB::table('ra_return_condition_checks')->where('ra_shop_id', $shopId)
            ->whereIn('ra_sale_return_line_id', $returnLines->pluck('id'))->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('ra_sale_return_line_id');
        $inspections = DB::table('ra_return_inspections')->where('ra_shop_id', $shopId)
            ->whereIn('ra_sale_return_line_id', $returnLines->pluck('id'))->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('ra_sale_return_line_id');
        $this->ensure($returnLines->isNotEmpty(), 'The return has no recorded items.');
        $lines = [];
        foreach ($returnLines as $line) {
            $original = $saleLines->get($line->ra_sale_line_id);
            $check = $checks->get($line->id);
            $inspection = $inspections->get($line->id);
            $this->ensure($original && (int) $line->quantity > 0 && (int) $line->quantity <= (int) $original->quantity
                && (int) $line->amount_pence >= 0 && (int) $line->amount_pence <= (int) $original->line_pence
                && (int) $line->vat_pence >= 0 && (int) $line->vat_pence <= (int) $original->vat_pence,
                'The returned items do not reconcile with their original sale lines.');
            $this->ensure($check && $inspection
                && in_array($inspection->disposition, ['restock', 'quarantine', 'discard'], true)
                && $check->condition === $inspection->condition && $line->condition === $inspection->condition
                && (bool) $line->restock === ($inspection->disposition === 'restock'),
                'Record a matching inspection and stock disposition for every returned item first.');
            $lines[] = ['sale_line_id' => (int) $line->ra_sale_line_id, 'return_line_id' => (int) $line->id,
                'description' => $original->product_name, 'sku' => $original->sku,
                'quantity' => (int) $line->quantity, 'amount_pence' => (int) $line->amount_pence,
                'vat_pence' => (int) $line->vat_pence, 'disposition' => $inspection->disposition];
        }
        $gross = (int) $returnLines->sum('amount_pence');
        $vat = (int) $returnLines->sum('vat_pence');
        $this->ensure($gross > 0 && $vat <= $gross, 'The return needs a positive reconciled amount.');
        $accountSummary = app(RaRetailTenderService::class)->current($shopId, (int)$sale->id, $lock);
        $accountCreditProof = null;
        $actualRefunded = $gross;
        if ($accountSummary !== null) {
            $credit = $accountSummary['credits']->firstWhere('ra_sale_return_id', $returnId);
            $this->ensure($credit && (int)$credit->total_pence === $gross && (int)$credit->vat_pence === $vat,
                'The complete returned goods and their recorded VAT must have a matching account credit.');
            $this->ensure($accountSummary['balance_due_pence'] === 0 && $accountSummary['refund_due_pence'] === 0
                && $accountSummary['pending_refund_pence'] === 0,
                'Settle the original payment account and complete any money due back before a separately paid replacement.');
            $refunds = $accountSummary['refunds']->where('ra_sale_return_id', $returnId)->where('status','completed');
            $actualRefunded = (int)$refunds->sum('amount_pence');
            $refundProof = $refunds->map(fn($refund) => ['refund_id'=>(int)$refund->id, 'credit_note_id'=>null,
                'account_credit_id'=>(int)$credit->id, 'amount_pence'=>(int)$refund->amount_pence,
                'method'=>$refund->method,'completed_at'=>$refund->completed_at,'credit_issued_at'=>$credit->issued_at])->values()->all();
            $accountCreditProof = ['account_credit_id'=>(int)$credit->id,
                'document_number'=>$credit->document['document_number'], 'goods_credit_pence'=>(int)$credit->total_pence,
                'actual_refunded_pence'=>$actualRefunded];
        } else {
        $allRefunds = DB::table('ra_sale_refunds')->where('ra_sale_id', $sale->id)
            ->whereIn('status', ['pending', 'completed'])->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        $this->ensure($allRefunds->every(fn ($refund) => (int) $refund->ra_shop_id === $shopId
                && (int) $refund->ra_branch_id === (int) $sale->ra_branch_id && (int) $refund->amount_pence > 0)
            && (int) $allRefunds->sum('amount_pence') <= (int) $sale->paid_pence,
            'The sale refund history has inconsistent scope or exceeds the recorded payment.');
        $refunds = $allRefunds->where('ra_sale_return_id', $returnId);
        $this->ensure($refunds->isNotEmpty() && $refunds->every(fn ($refund) => $refund->status === 'completed'
            && $refund->completed_at && in_array($refund->method, ['cash', 'card_recorded', 'bank_transfer_recorded'], true)),
            'Complete the full recorded refund before starting a separately paid replacement sale.');
        $refundProof = [];
        $creditedVat = 0;
        foreach ($refunds as $refund) {
            $credits = DB::table('ra_credit_notes')->where('ra_sale_refund_id', $refund->id)->orderBy('id')
                ->when($lock, fn ($query) => $query->lockForUpdate())->get();
            $credit = $credits->first();
            $this->ensure($credits->count() === 1 && $credit && (int) $credit->ra_shop_id === $shopId
                && (int) $credit->ra_branch_id === (int) $sale->ra_branch_id
                && (int) $credit->ra_sale_id === (int) $sale->id && (int) $credit->ra_sale_return_id === $returnId
                && (int) $credit->total_pence === (int) $refund->amount_pence
                && (int) $credit->vat_pence >= 0 && (int) $credit->net_pence >= 0
                && (int) $credit->net_pence + (int) $credit->vat_pence === (int) $credit->total_pence,
                'Each completed refund needs its matching, reconciled credit note.');
            $creditedVat += (int) $credit->vat_pence;
            $refundProof[] = ['refund_id' => (int) $refund->id, 'credit_note_id' => (int) $credit->id,
                'amount_pence' => (int) $refund->amount_pence, 'method' => $refund->method,
                'completed_at' => $refund->completed_at, 'credit_issued_at' => $credit->issued_at];
        }
        $this->ensure((int) $refunds->sum('amount_pence') === $gross && $creditedVat === $vat,
            'The full return amount and its recorded VAT must be credited before a replacement sale.');
        }
        $customer = $sale->ra_customer_id ? DB::table('ra_customers')->where('ra_shop_id', $shopId)
            ->where('id', $sale->ra_customer_id)->when($lock, fn ($query) => $query->sharedLock())->first() : null;
        $this->ensure(!$sale->ra_customer_id || $customer !== null, 'The original sale customer is not available in this shop.');
        return ['shop_id' => $shopId, 'return_id' => $returnId, 'source_sale_id' => (int) $sale->id,
            'branch_id' => (int) $sale->ra_branch_id, 'branch_name' => $branch->name,
            'customer_id' => $customer ? (int) $customer->id : null, 'customer_name' => $customer?->name,
            'return_pence' => $gross, 'refunded_pence' => $actualRefunded, 'lines' => $lines,
            'account_credit_proof' => $accountCreditProof,
            'refund_proof' => $refundProof, 'reason' => $return->reason];
    }

    public function preview(Request $request, int $returnId): array
    {
        $shop = $this->shop($request);
        $return = DB::table('ra_sale_returns')->where('ra_shop_id', $shop)->where('id', $returnId)->first();
        abort_unless($return, 404);
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', $return->ra_sale_id)->first();
        abort_unless($sale, 404);
        $branch = $this->branch($request, $shop, (int) $return->ra_branch_id, false);
        $existing = DB::table('ra_retail_exchanges')->where('ra_shop_id', $shop)->where('ra_sale_return_id', $returnId)->value('id');
        $preview = ['shop_id' => $shop, 'return_id' => $returnId, 'source_sale_id' => (int) $sale->id,
            'branch_id' => (int) $return->ra_branch_id, 'branch_name' => $branch->name,
            'customer_id' => $sale->ra_customer_id ? (int) $sale->ra_customer_id : null,
            'customer_name' => null, 'return_pence' => 0, 'refunded_pence' => 0, 'lines' => [],
            'eligible' => false, 'blockers' => [], 'existing_exchange_id' => $existing ? (int) $existing : null];
        try {
            $preview = array_merge($preview, $this->context($request, $shop, $returnId, false), ['eligible' => true]);
        } catch (ValidationException $error) {
            $preview['blockers'] = collect($error->errors())->flatten()->all();
        }
        return $preview;
    }

    public function lockForCheckout(Request $request, int $shopId, int $branchId, ?int $customerId, int $returnId): array
    {
        $this->transaction();
        abort_unless($this->shop($request) === $shopId, 403);
        $context = $this->context($request, $shopId, $returnId, true);
        $this->ensure($context['branch_id'] === $branchId, 'Use the original return branch for this replacement sale.');
        $this->ensure($context['customer_id'] === null || $context['customer_id'] === $customerId,
            'Select the original sale customer for this linked replacement.');
        if ($customerId !== null) {
            $this->ensure((bool) DB::table('ra_customers')->where('ra_shop_id', $shopId)->where('id', $customerId)
                ->sharedLock()->first(['id']), 'The replacement customer must belong to this shop.');
        }
        $context['replacement_customer_id'] = $customerId;
        return $context;
    }

    private function encode(array $data): string
    {
        $canonical = function (array $value) use (&$canonical): array {
            if (!array_is_list($value)) ksort($value);
            foreach ($value as $key => $child) {
                if (is_array($child)) $value[$key] = $canonical($child);
            }
            return $value;
        };
        return json_encode($canonical($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function recordReplacement(Request $request, array $context, int $newSaleId): int
    {
        $this->transaction();
        $shop = $this->shop($request);
        abort_unless($shop === $context['shop_id'], 403);
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', $newSaleId)->lockForUpdate()->first();
        $this->ensure($sale && $sale->status === 'completed' && (int) $sale->id > $context['source_sale_id']
            && (int) $sale->ra_branch_id === $context['branch_id']
            && ($sale->ra_customer_id === null ? null : (int) $sale->ra_customer_id) === $context['replacement_customer_id']
            && (int) $sale->total_pence > 0 && (int) $sale->paid_pence === (int) $sale->total_pence
            && in_array($sale->payment_method, ['cash', 'card_recorded', 'bank_transfer_recorded', 'split_recorded'], true),
            'A linked replacement must be a new, fully paid sale in the same branch for the selected customer.');
        if ($sale->payment_method === 'split_recorded') {
            $account = app(RaRetailTenderService::class)->current($shop, $newSaleId, true);
            $this->ensure($account !== null && $account['paid_pence'] === (int)$sale->total_pence
                && $account['credited_pence'] === 0 && $account['refunded_pence'] === 0
                && $account['balance_due_pence'] === 0 && $account['events']->count() === 1,
                'Record the full split replacement payment separately before linking the exchange.');
        } else {
        $payments = DB::table('ra_payments')->where('ra_sale_id', $newSaleId)->orderBy('id')->lockForUpdate()->get();
        $this->ensure($payments->isNotEmpty() && (int) $payments->sum('amount_pence') === (int) $sale->total_pence
            && $payments->every(fn ($payment) => (int) $payment->amount_pence > 0 && $payment->method === $sale->payment_method),
            'Record the full replacement payment separately; returned credit is not a payment method.');
        }
        $this->ensure(!DB::table('ra_retail_exchanges')->where('ra_sale_return_id', $context['return_id'])
            ->orWhere('replacement_sale_id', $newSaleId)->first(['id']),
            'This return or replacement sale is already linked.');
        $documents = app(RaRetailDocuments::class);
        $original = $documents->saleForDisplay($shop, $context['source_sale_id']);
        $replacement = $documents->saleForDisplay($shop, $newSaleId);
        $this->ensure($replacement['source'] === 'issued_snapshot', 'The replacement receipt must be saved before the exchange link.');
        $snapshot = ['version' => 1, 'reference' => 'EX-'.str_pad((string) $newSaleId, 6, '0', STR_PAD_LEFT),
            'created_at' => now()->toDateTimeString(), 'shop_id' => $shop, 'branch_id' => $context['branch_id'],
            'return_id' => $context['return_id'], 'original_sale_id' => $context['source_sale_id'], 'replacement_sale_id' => $newSaleId,
            'original_document_number' => $original['document_number'], 'original_sale_date' => $original['issued_at'],
            'original_identity_source' => $original['source'],
            'replacement_document_number' => $replacement['document_number'], 'replacement_sale_date' => $replacement['issued_at'],
            'seller' => $replacement['seller'], 'buyer' => $replacement['buyer'],
            'returned_lines' => array_map(fn ($line) => array_diff_key($line, ['vat_pence' => true]), $context['lines']),
            'replacement_lines' => array_map(fn ($line) => array_intersect_key($line,
                array_flip(['description', 'sku', 'quantity', 'gross_pence', 'serial', 'margin', 'stockbook_number'])), $replacement['lines']),
            'refunds' => $context['refund_proof'], 'refunded_pence' => $context['refunded_pence'],
            'replacement_pence' => (int) $sale->total_pence,
            'difference_pence' => (int) $sale->total_pence - $context['refunded_pence'],
            'replacement_payment_method' => $sale->payment_method,
        ];
        if (!empty($context['account_credit_proof'])) $snapshot['account_credit_proof'] = $context['account_credit_proof'];
        $json = $this->encode($snapshot);
        try {
            $id = DB::table('ra_retail_exchanges')->insertGetId([
            'ra_shop_id' => $shop, 'ra_branch_id' => $context['branch_id'],
            'original_sale_id' => $context['source_sale_id'], 'ra_sale_return_id' => $context['return_id'],
            'replacement_sale_id' => $newSaleId, 'created_by' => $request->user()->id,
            'refunded_pence' => $context['refunded_pence'], 'replacement_pence' => (int) $sale->total_pence,
            'difference_pence' => $snapshot['difference_pence'], 'snapshot' => $json,
            'snapshot_sha256' => hash('sha256', $json), 'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $error) {
            throw ValidationException::withMessages(['original_return_id' =>
                'This return or replacement sale is already linked. Open its exchange confirmation.']);
        }
        DB::table('ra_audit_logs')->insert([
            'ra_shop_id' => $shop, 'actor_id' => $request->user()->id, 'action' => 'sale_exchange.linked',
            'details' => json_encode(['exchange_id' => $id, 'return_id' => $context['return_id'],
                'original_sale_id' => $context['source_sale_id'], 'replacement_sale_id' => $newSaleId,
                'refund_ids' => array_column($context['refund_proof'], 'refund_id'),
                'credit_note_ids' => array_column($context['refund_proof'], 'credit_note_id'),
                'refund_and_replacement_paid_separately' => true], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return (int) $id;
    }

    public function confirmation(Request $request, int $id): array
    {
        $shop = $this->shop($request, false);
        $exchange = DB::table('ra_retail_exchanges')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($exchange, 404);
        $this->branch($request, $shop, (int) $exchange->ra_branch_id, false, false);
        try {
            $snapshot = json_decode($exchange->snapshot, true, 512, JSON_THROW_ON_ERROR);
            abort_unless(is_array($snapshot) && ($snapshot['version'] ?? null) === 1
                && ($snapshot['shop_id'] ?? null) === (int) $exchange->ra_shop_id
                && ($snapshot['branch_id'] ?? null) === (int) $exchange->ra_branch_id
                && ($snapshot['return_id'] ?? null) === (int) $exchange->ra_sale_return_id
                && ($snapshot['original_sale_id'] ?? null) === (int) $exchange->original_sale_id
                && ($snapshot['replacement_sale_id'] ?? null) === (int) $exchange->replacement_sale_id
                && ($snapshot['refunded_pence'] ?? null) === (int) $exchange->refunded_pence
                && ($snapshot['replacement_pence'] ?? null) === (int) $exchange->replacement_pence
                && ($snapshot['difference_pence'] ?? null) === (int) $exchange->difference_pence
                && hash_equals($exchange->snapshot_sha256, hash('sha256', $this->encode($snapshot))),
                409, 'The exchange confirmation needs an integrity review.');
        } catch (\JsonException $error) {
            abort(409, 'The exchange confirmation needs an integrity review.');
        }
        return $snapshot;
    }
}
