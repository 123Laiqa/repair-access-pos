<?php

namespace App\Services;

use App\Support\RaRetailCashLedger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Append-only recorded tender ledger. This class never requests a payment-provider operation. */
final class RaRetailTenderService
{
    private const METHODS = ['cash', 'card_recorded', 'bank_transfer_recorded'];
    private const MAX_PENCE = 999999999999;

    private function transaction(): void
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Retail payment posting requires a transaction.');
    }

    public function encode(array $value): string
    {
        $canonical = function (array $items) use (&$canonical): array {
            if (!array_is_list($items)) ksort($items);
            foreach ($items as $key => $item) if (is_array($item)) $items[$key] = $canonical($item);
            return $items;
        };
        return json_encode($canonical($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function ensure(bool $condition, string $message = 'The retail payment account needs an integrity review.'): void
    {
        abort_unless($condition, 409, $message);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['tenders' => $message]);
    }

    /** Decimal input is converted using integer arithmetic; no floating-point money. */
    public function normalize(array $tenders): array
    {
        if (count($tenders) > 10) $this->invalid('Use at most ten payment entries.');
        $normalized = [];
        foreach ($tenders as $row) {
            if (!is_array($row) || array_diff(array_keys($row), ['method', 'amount', 'reference'])) {
                $this->invalid('Each payment needs a method, amount in pounds and optional reference.');
            }
            $method = $row['method'] ?? '';
            $reference = $row['reference'] ?? null;
            $amount = $row['amount'] ?? '';
            if (!is_string($method) || (!is_null($reference) && !is_string($reference))
                || (!is_string($amount) && !is_int($amount) && $amount !== null)) {
                $this->invalid('Enter payment amounts in pounds with at most two decimal places.');
            }
            $method = trim($method); $reference = trim((string) $reference); $amount = trim((string) $amount);
            if (mb_strlen($reference) > 160 || preg_match('/[\x00-\x1f\x7f]/', $reference)) {
                $this->invalid('Use a payment reference of at most 160 characters on one line.');
            }
            if ($method !== '' && !in_array($method, self::METHODS, true)) $this->invalid('Choose cash, recorded card or recorded bank transfer.');
            if ($amount === '') {
                if ($reference !== '') $this->invalid('A payment reference needs a positive received amount.');
                continue;
            }
            if (!preg_match('/\A([0-9]{1,10})(?:\.([0-9]{1,2}))?\z/', $amount, $parts)) {
                $this->invalid('Enter a non-negative payment amount in pounds with at most two decimal places.');
            }
            $pence = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
            if ($pence > self::MAX_PENCE) $this->invalid('The payment amount is too large.');
            if ($pence === 0) {
                if ($reference !== '') $this->invalid('A payment reference needs a positive received amount.');
                continue;
            }
            if (!in_array($method, self::METHODS, true)) $this->invalid('Choose a method for every positive payment.');
            $normalized[] = ['method' => $method, 'received_pence' => $pence, 'reference' => $reference === '' ? null : $reference];
        }
        return $normalized;
    }

    public function plan(array $normalized, int $duePence, bool $allowBalanceDue = false): array
    {
        if ($duePence < 0 || $duePence > self::MAX_PENCE || count($normalized) > 10) $this->invalid('The balance needs review before recording payment.');
        $noncash = 0; $received = 0;
        foreach ($normalized as $row) {
            if (!is_array($row) || !in_array($row['method'] ?? null, self::METHODS, true)
                || !is_int($row['received_pence'] ?? null) || $row['received_pence'] < 1
                || $row['received_pence'] > self::MAX_PENCE || !array_key_exists('reference', $row)
                || ($row['reference'] !== null && !is_string($row['reference']))) $this->invalid('The payment entries are invalid.');
            $received += $row['received_pence'];
            if ($row['method'] !== 'cash') $noncash += $row['received_pence'];
        }
        if ($received > self::MAX_PENCE || $noncash > $duePence) $this->invalid('Recorded card and bank payments cannot exceed the remaining balance.');
        $remainingCash = $duePence - $noncash; $tenders = []; $applied = 0; $change = 0;
        foreach ($normalized as $row) {
            $accepted = $row['method'] === 'cash' ? min($row['received_pence'], $remainingCash) : $row['received_pence'];
            if ($accepted < 1) $this->invalid('Remove a cash entry that is not needed to pay this balance.');
            $rowChange = $row['received_pence'] - $accepted;
            if ($row['method'] === 'cash') $remainingCash -= $accepted;
            $tenders[] = ['method' => $row['method'], 'received_pence' => $row['received_pence'],
                'amount_pence' => $accepted, 'change_pence' => $rowChange, 'reference' => $row['reference']];
            $applied += $accepted; $change += $rowChange;
        }
        if (!$allowBalanceDue && $applied < $duePence) $this->invalid('Record the full payment, or explicitly authorize the named customer\'s remaining balance.');
        return ['received_pence' => $received, 'applied_pence' => $applied, 'change_pence' => $change,
            'balance_due_pence' => $duePence - $applied, 'tenders' => $tenders];
    }

    private function eventHash(int $shopId, int $branchId, int $saleId, ?int $actorId, string $kind, array $normalized): string
    {
        return hash('sha256', $this->encode(['shop_id' => $shopId, 'branch_id' => $branchId,
            'sale_id' => $saleId, 'actor_id' => $actorId, 'event_kind' => $kind, 'tenders' => $normalized]));
    }

    private function sourceTenders(array $tenders): array
    {
        return array_map(fn ($line) => ['method' => $line['method'], 'received_pence' => $line['received_pence'],
            'reference' => $line['reference']], $tenders);
    }

    private function audit(int $shopId, int $actorId, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actorId,
            'action' => $action, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function saveEvent(object $account, int $actorId, string $requestKey, string $kind, array $plan): int
    {
        $this->transaction();
        $receivedAt = now()->toDateTimeString();
        $hash = $this->eventHash((int) $account->ra_shop_id, (int) $account->ra_branch_id,
            (int) $account->ra_sale_id, $actorId, $kind, $this->sourceTenders($plan['tenders']));
        try {
            $id = DB::table('ra_retail_payment_events')->insertGetId([
                'ra_retail_payment_account_id' => $account->id, 'ra_shop_id' => $account->ra_shop_id,
                'ra_branch_id' => $account->ra_branch_id, 'ra_sale_id' => $account->ra_sale_id,
                'created_by' => $actorId, 'event_kind' => $kind, 'status' => 'recorded',
                'initial_sale_id' => $kind === 'checkout' ? $account->ra_sale_id : null,
                'request_key' => $requestKey, 'request_sha256' => $hash,
                'received_pence' => $plan['received_pence'], 'applied_pence' => $plan['applied_pence'],
                'change_pence' => $plan['change_pence'], 'received_at' => $receivedAt,
                'snapshot' => '{}', 'snapshot_sha256' => str_repeat('0', 64), 'created_at' => $receivedAt,
            ]);
        } catch (UniqueConstraintViolationException $error) {
            abort(409, 'This payment form was already used for another payment. Open the account again.');
        }
        $tenders = [];
        foreach ($plan['tenders'] as $tender) {
            $payment = DB::table('ra_payments')->insertGetId(['ra_sale_id' => $account->ra_sale_id,
                'method' => $tender['method'], 'amount_pence' => $tender['amount_pence'],
                'created_at' => $receivedAt, 'updated_at' => $receivedAt]);
            DB::table('ra_retail_payment_event_lines')->insert(['ra_retail_payment_event_id' => $id,
                'ra_payment_id' => $payment, 'method' => $tender['method'], 'amount_pence' => $tender['amount_pence'],
                'received_pence' => $tender['received_pence'], 'change_pence' => $tender['change_pence'],
                'reference' => $tender['reference'], 'received_at' => $receivedAt, 'created_at' => $receivedAt]);
            $tenders[] = ['payment_id' => (int) $payment] + $tender;
        }
        $snapshot = ['version' => 1, 'kind' => 'payment', 'source' => 'issued_snapshot', 'event_id' => (int) $id,
            'account_id' => (int) $account->id, 'shop_id' => (int) $account->ra_shop_id,
            'branch_id' => (int) $account->ra_branch_id, 'sale_id' => (int) $account->ra_sale_id,
            'document_number' => 'PAY-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT),
            'original_sale_number' => 'RA-'.str_pad((string) $account->ra_sale_id, 6, '0', STR_PAD_LEFT),
            'event_kind' => $kind, 'status' => 'recorded', 'currency' => 'GBP',
            'received_at' => $receivedAt, 'created_by' => $actorId,
            'totals' => ['received_pence' => $plan['received_pence'], 'applied_pence' => $plan['applied_pence'],
                'change_pence' => $plan['change_pence']], 'tenders' => $tenders];
        $json = $this->encode($snapshot);
        DB::table('ra_retail_payment_events')->where('id', $id)->update([
            'snapshot' => $json, 'snapshot_sha256' => hash('sha256', $json)]);
        foreach ($tenders as $tender) {
            if ($tender['method'] === 'cash') RaRetailCashLedger::recordPayment((int) $account->ra_shop_id, $tender['payment_id'], $actorId);
        }
        $this->audit((int) $account->ra_shop_id, $actorId, 'retail_payment.recorded', [
            'account_id' => (int) $account->id, 'sale_id' => (int) $account->ra_sale_id, 'event_id' => (int) $id,
            'event_kind' => $kind, 'applied_pence' => $plan['applied_pence'], 'change_pence' => $plan['change_pence'],
            'payment_ids' => array_column($tenders, 'payment_id'), 'external_transfer_performed' => false]);
        return (int) $id;
    }

    public function recordInitial(int $shopId, int $saleId, int $actorId, string $requestKey, array $plan): int
    {
        $this->transaction();
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shopId)->where('id', $saleId)->lockForUpdate()->first();
        $this->ensure($sale && $sale->status === 'completed' && $sale->payment_method === 'split_recorded'
            && (int) $sale->paid_pence === $plan['applied_pence'] && (int) $sale->tendered_pence === $plan['received_pence']
            && (int) $sale->change_pence === $plan['change_pence']
            && (int) $sale->total_pence - (int) $sale->paid_pence === $plan['balance_due_pence']);
        $this->ensure(!DB::table('ra_retail_payment_accounts')->where('ra_sale_id', $saleId)->exists()
            && !DB::table('ra_payments')->where('ra_sale_id', $saleId)->exists());
        $id = DB::table('ra_retail_payment_accounts')->insertGetId([
            'ra_shop_id' => $shopId, 'ra_branch_id' => $sale->ra_branch_id, 'ra_sale_id' => $saleId,
            'ra_customer_id' => $sale->ra_customer_id, 'created_by' => $actorId, 'version' => 1,
            'original_total_pence' => $sale->total_pence, 'original_vat_pence' => $sale->vat_pence,
            'initial_paid_pence' => $sale->paid_pence, 'initial_tendered_pence' => $sale->tendered_pence,
            'initial_change_pence' => $sale->change_pence, 'created_at' => now(),
        ]);
        $account = DB::table('ra_retail_payment_accounts')->where('id', $id)->first();
        return $this->saveEvent($account, $actorId, $requestKey, 'checkout', $plan);
    }

    public function recordPayment(int $shopId, int $saleId, int $actorId, string $requestKey, array $normalized): int
    {
        abort_unless(config('ra_financial.actions_enabled', false), 403, 'Financial recording actions are currently disabled.');
        return DB::transaction(function () use ($shopId, $saleId, $actorId, $requestKey, $normalized) {
            // Every payment, credit and refund for this invoice owns the same sale row.
            $sale = DB::table('ra_sales')->where('ra_shop_id', $shopId)->where('id', $saleId)->lockForUpdate()->first();
            abort_unless($sale, 404);
            $this->authorizeActor($shopId, (int) $sale->ra_branch_id, $actorId);
            $summary = $this->current($shopId, $saleId, true);
            $this->ensure($summary !== null, 'This sale uses the original fully paid receipt workflow.');
            $existing = $summary['events']->firstWhere('request_key', $requestKey)
                ?? DB::table('ra_retail_payment_events')->where('ra_shop_id', $shopId)->where('request_key', $requestKey)->first();
            $hash = $this->eventHash($shopId, (int) $sale->ra_branch_id, $saleId, $actorId, 'collection', $normalized);
            if ($existing) {
                $this->ensure((int) $existing->ra_sale_id === $saleId && $existing->event_kind === 'collection'
                    && (int) $existing->created_by === $actorId && hash_equals($existing->request_sha256, $hash),
                    'This payment form was already used for different details.');
                $this->ensure($summary['events']->contains('id', $existing->id));
                return (int) $existing->id;
            }
            $this->ensure($summary['pending_refund_pence'] === 0, 'Resolve the pending refund before recording another payment.');
            $this->ensure(!DB::table('ra_sale_voids')->where('ra_shop_id', $shopId)->where('ra_sale_id', $saleId)
                ->whereNotIn('status', ['cancelled', 'rejected'])->lockForUpdate()->first(['id']),
                'Withdraw or resolve the active void request before recording payment.');
            if ($summary['balance_due_pence'] < 1) $this->invalid('This account has no outstanding balance to collect.');
            $plan = $this->plan($normalized, $summary['balance_due_pence'], true);
            if ($plan['applied_pence'] < 1) $this->invalid('Record at least one positive payment actually received.');
            $id = $this->saveEvent($summary['account'], $actorId, $requestKey, 'collection', $plan);
            $this->current($shopId, $saleId, true);
            return $id;
        }, 3);
    }

    public function authorizeActor(int $shopId, int $branchId, int $actorId): void
    {
        $user = DB::table('users')->where('id', $actorId)->where('ra_shop_id', $shopId)
            ->where('ra_status', 'active')->whereNull('deleted_at')->first();
        abort_unless($user && in_array($user->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $shopId)->where('status', 'approved')->exists()
            && DB::table('ra_branches')->where('id', $branchId)->where('ra_shop_id', $shopId)->where('is_active', true)->exists(), 403);
        if ($user->ra_role !== 'owner') abort_unless(DB::table('ra_branch_user')->where('ra_shop_id', $shopId)
            ->where('ra_branch_id', $branchId)->where('user_id', $actorId)->exists(), 403, 'Branch access denied.');
    }

    private function decode(object $row): array
    {
        try { $value = json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { abort(409, 'The saved payment or credit document needs an integrity review.'); }
        $this->ensure(is_array($value) && ($value['version'] ?? null) === 1
            && is_string($row->snapshot_sha256) && hash_equals($row->snapshot_sha256, hash('sha256', $this->encode($value))));
        return $value;
    }

    private function scoped(object $row, object $account): bool
    {
        return (int) $row->ra_shop_id === (int) $account->ra_shop_id
            && (int) $row->ra_branch_id === (int) $account->ra_branch_id
            && (int) $row->ra_sale_id === (int) $account->ra_sale_id;
    }

    public function current(int $shopId, int $saleId, bool $lock = false): ?array
    {
        if (!$lock && DB::transactionLevel() === 0) {
            // One snapshot across all read-only statements, never a fractured live balance.
            return DB::transaction(fn () => $this->summarize($shopId, $saleId, false));
        }
        return $this->summarize($shopId, $saleId, $lock);
    }

    private function summarize(int $shopId, int $saleId, bool $lock, ?int $pendingCreditReturn = null, bool $constructing = false): ?array
    {
        if ($lock) $this->transaction();
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shopId)->where('id', $saleId)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_unless($sale, 404);
        $account = DB::table('ra_retail_payment_accounts')->where('ra_sale_id', $saleId)
            ->when($lock && $sale->payment_method === 'split_recorded', fn ($q) => $q->lockForUpdate())->first();
        if (!$account) {
            $this->ensure($sale->payment_method !== 'split_recorded', 'This split-payment sale is missing its account record.');
            return null;
        }
        $this->ensure((int) $sale->ra_shop_id === (int) $account->ra_shop_id
            && (int) $sale->ra_branch_id === (int) $account->ra_branch_id && (int) $account->ra_shop_id === $shopId
            && (int) $account->ra_sale_id === $saleId && (int) $account->version === 1
            && $sale->status === 'completed' && $sale->payment_method === 'split_recorded'
            && (int) $sale->ra_customer_id === (int) $account->ra_customer_id
            && (int) $sale->total_pence === (int) $account->original_total_pence
            && (int) $sale->vat_pence === (int) $account->original_vat_pence
            && (int) $sale->paid_pence === (int) $account->initial_paid_pence
            && (int) $sale->tendered_pence === (int) $account->initial_tendered_pence
            && (int) $sale->change_pence === (int) $account->initial_change_pence
            && (int) $sale->total_pence > 0 && (int) $sale->vat_pence >= 0
            && (int) $sale->vat_pence <= (int) $sale->total_pence
            && (int) $sale->subtotal_pence + (int) $sale->vat_pence === (int) $sale->total_pence
            && (int) $sale->paid_pence >= 0 && (int) $sale->paid_pence <= (int) $sale->total_pence
            && ((int) $sale->paid_pence === (int) $sale->total_pence || $sale->ra_customer_id !== null));
        $events = DB::table('ra_retail_payment_events')->where(fn ($q) => $q->where('ra_retail_payment_account_id', $account->id)
            ->orWhere('ra_sale_id', $saleId))->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $rawPayments = DB::table('ra_payments')->where('ra_sale_id', $saleId)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('id');
        $eventLines = DB::table('ra_retail_payment_event_lines')->whereIn('ra_retail_payment_event_id', $events->pluck('id'))
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()->groupBy('ra_retail_payment_event_id');
        $initial = null; $mapped = []; $payments = collect(); $paid = 0;
        foreach ($events as $event) {
            $this->ensure($this->scoped($event, $account) && (int) $event->ra_retail_payment_account_id === (int) $account->id
                && $event->status === 'recorded' && in_array($event->event_kind, ['checkout', 'collection'], true));
            $document = $this->decode($event); $tenders = []; $received = $applied = $change = 0;
            foreach ($eventLines->get($event->id, collect()) as $line) {
                $payment = $rawPayments->get($line->ra_payment_id);
                $this->ensure($payment && !isset($mapped[$payment->id])
                    && in_array($line->method, self::METHODS, true) && $payment->method === $line->method
                    && (int) $payment->amount_pence === (int) $line->amount_pence && (int) $line->amount_pence > 0
                    && (int) $line->received_pence >= (int) $line->amount_pence
                    && (int) $line->received_pence - (int) $line->change_pence === (int) $line->amount_pence
                    && (int) $line->change_pence >= 0 && ($line->method === 'cash' || (int) $line->change_pence === 0)
                    && $line->received_at === $event->received_at && $payment->created_at === $event->received_at);
                $mapped[$payment->id] = true;
                $tenders[] = ['payment_id' => (int) $payment->id, 'method' => $line->method,
                    'amount_pence' => (int) $line->amount_pence, 'received_pence' => (int) $line->received_pence,
                    'change_pence' => (int) $line->change_pence, 'reference' => $line->reference];
                $received += (int) $line->received_pence; $applied += (int) $line->amount_pence; $change += (int) $line->change_pence;
                $payment->event_id = (int) $event->id; $payment->received_at = $event->received_at;
                $payment->reference = $line->reference; $payments->push($payment);
            }
            $this->ensure(count($tenders) <= 10 && $received === (int) $event->received_pence
                && $applied === (int) $event->applied_pence && $change === (int) $event->change_pence
                && $received - $change === $applied && $applied >= 0 && $received <= self::MAX_PENCE
                && ($document['kind'] ?? null) === 'payment' && ($document['source'] ?? null) === 'issued_snapshot'
                && ($document['event_id'] ?? null) === (int) $event->id && ($document['account_id'] ?? null) === (int) $account->id
                && ($document['shop_id'] ?? null) === $shopId && ($document['branch_id'] ?? null) === (int) $account->ra_branch_id
                && ($document['sale_id'] ?? null) === $saleId && ($document['currency'] ?? null) === 'GBP'
                && ($document['status'] ?? null) === 'recorded' && ($document['event_kind'] ?? null) === $event->event_kind
                && ($document['document_number'] ?? null) === 'PAY-'.str_pad((string) $event->id, 6, '0', STR_PAD_LEFT)
                && ($document['original_sale_number'] ?? null) === 'RA-'.str_pad((string) $saleId, 6, '0', STR_PAD_LEFT)
                && ($document['received_at'] ?? null) === $event->received_at
                && ($document['created_by'] ?? null) === ($event->created_by === null ? null : (int) $event->created_by)
                && is_array($document['tenders'] ?? null) && $this->encode($document['tenders']) === $this->encode($tenders)
                && is_array($document['totals'] ?? null) && $this->encode($document['totals']) === $this->encode(['applied_pence' => $applied, 'change_pence' => $change, 'received_pence' => $received])
                && hash_equals($event->request_sha256, $this->eventHash($shopId, (int) $account->ra_branch_id,
                    $saleId, $event->created_by === null ? null : (int) $event->created_by, $event->event_kind, $this->sourceTenders($tenders))));
            if ($event->event_kind === 'checkout') {
                $this->ensure($initial === null && (int) $event->initial_sale_id === $saleId
                    && $applied === (int) $account->initial_paid_pence && $received === (int) $account->initial_tendered_pence
                    && $change === (int) $account->initial_change_pence);
                $initial = $event;
            } else $this->ensure($event->initial_sale_id === null && $applied > 0);
            $event->document = $document; $paid += $applied;
        }
        $this->ensure($initial !== null && count($mapped) === $rawPayments->count()
            && $paid >= 0 && $paid <= (int) $sale->total_pence);
        $credits = DB::table('ra_retail_account_credits')->where(fn ($q) => $q->where('ra_retail_payment_account_id', $account->id)
            ->orWhere('ra_sale_id', $saleId))->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $returns = DB::table('ra_sale_returns')->where('ra_sale_id', $saleId)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('id');
        $returnLines = DB::table('ra_sale_return_lines')->whereIn('ra_sale_return_id', $returns->keys())->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->groupBy('ra_sale_return_id');
        $saleLines = DB::table('ra_sale_lines')->where('ra_sale_id', $saleId)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('id');
        $credited = 0; $creditedReturns = []; $creditedByLine = []; $original = null;
        $saved = DB::table('ra_retail_sale_documents')->where('ra_sale_id', $saleId)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (!$saved) {
            // Only recordSale's explicit construction call may observe its not-yet-issued
            // invoice, inside the same new-checkout transaction. GET cannot reconstruct it.
            $this->ensure($constructing && DB::transactionLevel() > 0 && $events->count() === 1
                && $credits->isEmpty() && $returns->isEmpty(),
                'The original issued invoice is missing. Review the account before recording or displaying its balance.');
        } else {
            $this->ensure($this->scoped($saved, $account));
            $original = $this->decode($saved);
            $this->validateOriginal($original);
            $this->ensure(($original['kind'] ?? null) === 'sale' && ($original['source'] ?? null) === 'issued_snapshot'
                && ($original['sale_id'] ?? null) === $saleId && ($original['shop_id'] ?? null) === $shopId
                && ($original['branch_id'] ?? null) === (int) $account->ra_branch_id
                && ($original['buyer']['customer_id'] ?? null) === ($account->ra_customer_id === null ? null : (int)$account->ra_customer_id)
                && ($original['totals']['gross_pence'] ?? null) === (int)$account->original_total_pence
                && ($original['totals']['recorded_vat_pence'] ?? null) === (int)$account->original_vat_pence
                && is_array($original['payment'] ?? null)
                && $this->encode($original['payment']) === $this->encode($this->initialBlock($account,$initial)),
                'The account differs from its original issued invoice and needs review before recording payment.');
            $this->ensure(count($original['lines']) === $saleLines->count());
            $lineGross=$lineVat=$customerVat=0; $hasMargin=false;
            foreach($original['lines'] as $item) {
                $line=$saleLines->get($item['sale_line_id']);
                $this->ensure($line && $item['sale_line_id'] === (int)$line->id
                    && ($item['product_id'] ?? null) === (int)$line->ra_product_id
                    && $item['quantity'] === (int)$line->quantity && $item['unit_pence'] === (int)$line->unit_pence
                    && $item['gross_pence'] === (int)$line->line_pence && $item['vat_bps'] === (int)$line->vat_bps
                    && $item['recorded_vat_pence'] === (int)$line->vat_pence && is_bool($item['margin'])
                    && $item['customer_vat_pence'] === ($item['margin'] ? 0 : (int)$line->vat_pence));
                $lineGross+=$item['gross_pence']; $lineVat+=$item['recorded_vat_pence'];
                $customerVat+=$item['customer_vat_pence']; $hasMargin=$hasMargin || $item['margin'];
            }
            $this->ensure($lineGross === (int)$account->original_total_pence && $lineVat === (int)$account->original_vat_pence
                && ($original['totals']['customer_vat_pence'] ?? null) === $customerVat
                && ($original['totals']['customer_net_pence'] ?? null) === $lineGross-$customerVat
                && ($original['has_margin'] ?? null) === $hasMargin);
        }
        foreach ($credits as $credit) {
            $return = $returns->get($credit->ra_sale_return_id);
            $this->ensure($this->scoped($credit, $account) && (int) $credit->ra_retail_payment_account_id === (int) $account->id
                && $return && $this->scoped($return, $account) && in_array($return->status, ['approved', 'completed'], true)
                && !isset($creditedReturns[$return->id]) && $credit->status === 'issued'
                && (int) $credit->total_pence >= 0 && (int) $credit->vat_pence >= 0
                && (int) $credit->net_pence + (int) $credit->vat_pence === (int) $credit->total_pence);
            $document = $this->decode($credit);
            $this->validateCredit($document, $credit, $account, $return, $returnLines->get($return->id, collect()), $saleLines, $original);
            $credit->document = $document; $creditedReturns[$return->id] = true; $credited += (int) $credit->total_pence;
            foreach ($document['returned_items'] as $item) {
                $id = $item['sale_line_id'];
                $creditedByLine[$id] ??= ['quantity' => 0, 'gross' => 0, 'vat' => 0];
                $creditedByLine[$id]['quantity'] += $item['return_quantity'];
                $creditedByLine[$id]['gross'] += $item['credited_gross_pence'];
                $creditedByLine[$id]['vat'] += $item['credited_vat_pence'];
                $source = $saleLines->get($id);
                $this->ensure($source && $creditedByLine[$id]['quantity'] <= (int) $source->quantity
                    && $creditedByLine[$id]['gross'] <= (int) $source->line_pence
                    && $creditedByLine[$id]['vat'] <= (int) $source->vat_pence);
            }
        }
        foreach ($returns as $return) {
            $this->ensure($this->scoped($return, $account));
            if (in_array($return->status, ['approved', 'completed'], true) && (int) $return->id !== $pendingCreditReturn) {
                $this->ensure(isset($creditedReturns[$return->id]), 'An approved account return is missing its goods credit.');
            }
        }
        $this->ensure($credited <= (int) $sale->total_pence);
        $refunds = DB::table('ra_sale_refunds')->where('ra_sale_id', $saleId)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
        if (!$saved) $this->ensure($refunds->isEmpty(), 'A new invoice cannot have existing refunds.');
        $links = DB::table('ra_retail_account_refunds')->where(fn ($q) => $q->where('ra_retail_payment_account_id', $account->id)
            ->orWhereIn('ra_sale_refund_id', $refunds->pluck('id')))->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('ra_sale_refund_id');
        $creditsById = $credits->keyBy('id'); $refunded = $pending = 0; $perCredit = [];
        $this->ensure($links->count() === $refunds->count());
        foreach ($refunds as $refund) {
            $link = $links->get($refund->id); $credit = $link ? $creditsById->get($link->ra_retail_account_credit_id) : null;
            $this->ensure($this->scoped($refund, $account) && $link && $credit
                && (int) $link->ra_retail_payment_account_id === (int) $account->id
                && (int) $link->amount_pence === (int) $refund->amount_pence && (int) $refund->amount_pence > 0
                && (int) $refund->ra_sale_return_id === (int) $credit->ra_sale_return_id
                && in_array($refund->method, self::METHODS, true) && in_array($refund->status, ['pending', 'completed', 'cancelled'], true)
                && $refund->allocation_request_sha256 === null && $refund->allocation_items_sha256 === null
                && ($refund->status !== 'completed' || ($refund->completed_at && $refund->settlement_reference && $refund->settlement_evidence)));
            if (in_array($refund->status, ['pending', 'completed'], true)) {
                $perCredit[$credit->id] = ($perCredit[$credit->id] ?? 0) + (int) $refund->amount_pence;
                $this->ensure($perCredit[$credit->id] <= (int) $credit->total_pence);
            }
            if ($refund->status === 'completed') $refunded += (int) $refund->amount_pence;
            if ($refund->status === 'pending') $pending += (int) $refund->amount_pence;
            $refund->account_credit_id = (int) $credit->id; $refund->account_refund_id = (int) $link->id;
        }
        $this->ensure(!DB::table('ra_credit_notes')->where('ra_sale_id', $saleId)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first(['id'])
            && !DB::table('ra_refund_line_allocations')->where('ra_sale_id', $saleId)
                ->when($lock, fn ($q) => $q->lockForUpdate())->first(['id']),
            'Account goods credits and money refunds must not also use legacy refund credits.');
        $balance = (int) $sale->total_pence - $credited - $paid + $refunded;
        $refundDue = max(0, -$balance);
        // Money may leave only the excess of receipts over the credited invoice.
        // A corrupted completed refund must never manufacture a new customer debt.
        $this->ensure($refunded <= $paid
            && $refunded <= max(0, $paid - ((int)$sale->total_pence - $credited))
            && $pending <= $refundDue);
        return ['account' => $account, 'gross_pence' => (int) $sale->total_pence, 'paid_pence' => $paid,
            'credited_pence' => $credited, 'refunded_pence' => $refunded, 'pending_refund_pence' => $pending,
            'balance_pence' => $balance, 'balance_due_pence' => max(0, $balance), 'refund_due_pence' => $refundDue,
            'available_refund_pence' => max(0, $refundDue - $pending), 'events' => $events, 'credits' => $credits,
            'refunds' => $refunds, 'payments' => $payments, 'initial_payment' => $this->initialBlock($account,$initial)];
    }

    private function initialBlock(object $account, object $initial): array
    {
        return ['version'=>2,'method'=>'split_recorded','account_id'=>(int)$account->id,
            'paid_pence'=>(int)$account->initial_paid_pence,'tendered_pence'=>(int)$account->initial_tendered_pence,
            'change_pence'=>(int)$account->initial_change_pence,
            'balance_due_pence'=>(int)$account->original_total_pence-(int)$account->initial_paid_pence,
            'tenders'=>$initial->document['tenders']];
    }

    public function initialForDocument(int $shopId, int $saleId, bool $constructing = false): ?array
    {
        if ($constructing) $this->transaction();
        $summary = $constructing ? $this->summarize($shopId,$saleId,false,null,true) : $this->current($shopId,$saleId);
        if ($summary === null) return null;
        return $summary['initial_payment'];
    }

    /** No call to Documents here: its tagged initial-payment reader calls this ledger. */
    private function validateOriginal(array $original): void
    {
        $rules = ['seller'=>'required|array','buyer'=>'required|array','lines'=>'required|array|min:1',
            'document_number'=>'required|string','issued_at'=>'required|string','currency'=>'required|in:GBP',
            'seller.name'=>'present|string','seller.branch_name'=>'present|string','seller.address'=>'present|string',
            'seller.address_recorded'=>'required|boolean','seller.vat_status'=>'present|string',
            'seller.phone'=>'present|nullable|string','seller.vat_number'=>'present|nullable|string',
            'buyer.name'=>'present|nullable|string','buyer.address'=>'present|nullable|string',
            'buyer.customer_id'=>'present|nullable|integer|min:1','lines.*.sale_line_id'=>'required|integer|min:1|distinct',
            'lines.*.margin'=>'required|boolean','totals'=>'required|array'];
        foreach(['description','sku'] as $key) $rules['lines.*.'.$key]='present|string';
        foreach(['serial','stockbook_number'] as $key) $rules['lines.*.'.$key]='present|nullable|string';
        foreach(['quantity','unit_pence','gross_pence','vat_bps','recorded_vat_pence','customer_vat_pence'] as $key)
            $rules['lines.*.'.$key]='required|integer|min:'.($key==='quantity'?'1':'0');
        foreach(['gross_pence','recorded_vat_pence','customer_vat_pence','customer_net_pence'] as $key)
            $rules['totals.'.$key]='required|integer|min:0';
        $this->ensure(Validator::make($original,$rules)->passes(), 'The original invoice document format needs an integrity review.');
    }

    private function creditReview(array $original): array
    {
        $missing = [];
        foreach (['seller name' => $original['seller']['name'],
            'seller address' => ($original['seller']['address_recorded'] ?? false) ? $original['seller']['address'] : null,
            'shop VAT registration number' => $original['seller']['vat_number'],
            'customer name' => $original['buyer']['name'], 'customer address' => $original['buyer']['address']] as $name => $value) {
            if (trim((string) $value) === '') $missing[] = 'The original invoice did not record '.$name.'.';
        }
        if (($original['seller']['vat_status'] ?? '') !== 'registered') $missing[] = 'Review the original supplier VAT registration status before treating this as a VAT credit note.';
        return $missing;
    }

    public function issueReturnCredit(int $shopId, int $returnId, int $actorId): int
    {
        $this->transaction();
        $reference = DB::table('ra_sale_returns')->where('ra_shop_id', $shopId)->where('id', $returnId)->first();
        abort_unless($reference, 404);
        $summary = $this->summarize($shopId, (int) $reference->ra_sale_id, true, $returnId);
        $this->ensure($summary !== null, 'This return uses the original refund and credit-note workflow.');
        $account = $summary['account'];
        $existing = $summary['credits']->firstWhere('ra_sale_return_id', $returnId);
        if ($existing) return (int) $existing->id;
        $return = DB::table('ra_sale_returns')->where('id', $returnId)->lockForUpdate()->first();
        $this->ensure($return && $this->scoped($return, $account) && $return->status === 'approved');
        $original = app(RaRetailDocuments::class)->saleForDisplay($shopId, (int) $account->ra_sale_id);
        $this->ensure($original['source'] === 'issued_snapshot', 'The original invoice snapshot is required before issuing an account credit.');
        $originalLines = collect($original['lines'])->keyBy('sale_line_id');
        $returnLines = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $returnId)->orderBy('id')->lockForUpdate()->get();
        $items = []; $gross = $vat = $customerVat = 0; $rates = []; $hasMargin = $hasStandard = false;
        foreach ($returnLines as $line) {
            $source = $originalLines->get((int) $line->ra_sale_line_id);
            $this->ensure($source && (int) $line->quantity > 0 && (int) $line->quantity <= $source['quantity']
                && (int) $line->amount_pence >= 0 && (int) $line->amount_pence <= $source['gross_pence']
                && (int) $line->vat_pence >= 0 && (int) $line->vat_pence <= min((int) $line->amount_pence, $source['recorded_vat_pence']));
            $itemVat = $source['margin'] ? 0 : (int) $line->vat_pence;
            $items[] = array_merge($source, ['return_line_id' => (int) $line->id, 'return_quantity' => (int) $line->quantity,
                'return_gross_pence' => (int) $line->amount_pence, 'return_vat_pence' => (int) $line->vat_pence,
                'credited_gross_pence' => (int) $line->amount_pence, 'credited_vat_pence' => (int) $line->vat_pence,
                'credited_customer_vat_pence' => $itemVat, 'credited_customer_net_pence' => (int) $line->amount_pence - $itemVat]);
            $gross += (int) $line->amount_pence; $vat += (int) $line->vat_pence; $customerVat += $itemVat;
            if ($source['margin']) $hasMargin = true;
            else {
                $hasStandard = true; $rate = $source['vat_bps'];
                $rates[$rate] ??= ['rate_bps' => $rate, 'gross_pence' => 0, 'net_pence' => 0, 'vat_pence' => 0];
                $rates[$rate]['gross_pence'] += (int) $line->amount_pence;
                $rates[$rate]['net_pence'] += (int) $line->amount_pence - $itemVat; $rates[$rate]['vat_pence'] += $itemVat;
            }
        }
        $this->ensure($items !== [] && $summary['credited_pence'] + $gross <= $summary['gross_pence']);
        ksort($rates, SORT_NUMERIC); $issuedAt = now()->toDateTimeString();
        $id = DB::table('ra_retail_account_credits')->insertGetId([
            'ra_retail_payment_account_id' => $account->id, 'ra_shop_id' => $shopId, 'ra_branch_id' => $account->ra_branch_id,
            'ra_sale_id' => $account->ra_sale_id, 'ra_sale_return_id' => $returnId, 'issued_by' => $actorId,
            'status' => 'issued', 'total_pence' => $gross, 'vat_pence' => $vat, 'net_pence' => $gross - $vat,
            'issued_at' => $issuedAt, 'snapshot' => '{}', 'snapshot_sha256' => str_repeat('0', 64), 'created_at' => $issuedAt]);
        $review = $this->creditReview($original);
        $document = ['version' => 1, 'kind' => 'account_credit', 'source' => 'issued_snapshot', 'credit_id' => (int) $id,
            'account_id' => (int) $account->id, 'shop_id' => $shopId, 'branch_id' => (int) $account->ra_branch_id,
            'sale_id' => (int) $account->ra_sale_id, 'return_id' => $returnId,
            'document_number' => 'ACN-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT),
            'original_sale_number' => $original['document_number'], 'original_sale_date' => $original['issued_at'],
            'original_sale_source' => 'issued_snapshot', 'issued_at' => $issuedAt, 'currency' => 'GBP', 'status' => 'issued',
            'document_status' => $review ? 'requires_review' : 'ready', 'review_reasons' => $review,
            'title' => $review ? 'Account credit confirmation' : 'Account credit note', 'reason' => $return->reason,
            'seller' => $original['seller'], 'buyer' => $original['buyer'], 'has_margin' => $hasMargin,
            'returned_items' => $items, 'item_allocation_version' => 1,
            'presentation' => $hasMargin ? ($hasStandard ? 'mixed' : 'margin_only') : 'standard',
            'totals' => ['gross_pence' => $gross, 'recorded_vat_pence' => $vat,
                'customer_vat_pence' => $hasStandard ? $customerVat : null,
                'customer_net_pence' => $hasStandard ? $gross - $customerVat : null, 'vat_rates' => array_values($rates)]];
        $json = $this->encode($document);
        DB::table('ra_retail_account_credits')->where('id', $id)->update(['snapshot' => $json, 'snapshot_sha256' => hash('sha256', $json)]);
        $this->current($shopId, (int) $account->ra_sale_id, true);
        $this->audit($shopId, $actorId, 'retail_account.credit_issued', ['account_id' => (int) $account->id,
            'account_credit_id' => (int) $id, 'sale_id' => (int) $account->ra_sale_id, 'return_id' => $returnId,
            'goods_credit_pence' => $gross, 'money_refund_created' => false]);
        return (int) $id;
    }

    private function validateCredit(array $document, object $credit, object $account, object $return, Collection $lines, Collection $saleLines, array $original): void
    {
        $rules = ['returned_items' => 'required|array|min:1', 'returned_items.*.return_line_id' => 'required|integer|min:1|distinct',
            'returned_items.*.sale_line_id' => 'required|integer|min:1|distinct', 'seller' => 'required|array', 'buyer' => 'required|array',
            'seller.name' => 'present|string', 'seller.branch_name' => 'present|string', 'seller.address' => 'present|string',
            'seller.phone' => 'present|nullable|string', 'seller.vat_number' => 'present|nullable|string',
            'buyer.name' => 'present|nullable|string', 'buyer.address' => 'present|nullable|string',
            'title' => 'required|string', 'reason' => 'required|string', 'review_reasons' => 'present|array', 'review_reasons.*' => 'string'];
        foreach (['description', 'sku'] as $key) $rules['returned_items.*.'.$key] = 'present|string';
        foreach (['serial', 'stockbook_number'] as $key) $rules['returned_items.*.'.$key] = 'present|nullable|string';
        $this->ensure(Validator::make($document, $rules)->passes());
        $this->ensure(($document['kind'] ?? null) === 'account_credit' && ($document['source'] ?? null) === 'issued_snapshot'
            && ($document['credit_id'] ?? null) === (int) $credit->id && ($document['account_id'] ?? null) === (int) $account->id
            && ($document['shop_id'] ?? null) === (int) $account->ra_shop_id && ($document['branch_id'] ?? null) === (int) $account->ra_branch_id
            && ($document['sale_id'] ?? null) === (int) $account->ra_sale_id && ($document['return_id'] ?? null) === (int) $return->id
            && ($document['document_number'] ?? null) === 'ACN-'.str_pad((string) $credit->id, 6, '0', STR_PAD_LEFT)
            && ($document['issued_at'] ?? null) === $credit->issued_at && ($document['currency'] ?? null) === 'GBP'
            && ($document['status'] ?? null) === 'issued' && ($document['item_allocation_version'] ?? null) === 1
            && $this->encode($document['seller']) === $this->encode($original['seller'] ?? [])
            && $this->encode($document['buyer']) === $this->encode($original['buyer'] ?? [])
            && ($document['original_sale_number'] ?? null) === ($original['document_number'] ?? null)
            && ($document['original_sale_date'] ?? null) === ($original['issued_at'] ?? null)
            && ($document['original_sale_source'] ?? null) === 'issued_snapshot'
            && ($document['review_reasons'] ?? null) === $this->creditReview($original)
            && ($document['document_status'] ?? null) === ($this->creditReview($original) ? 'requires_review' : 'ready')
            && ($document['title'] ?? null) === ($this->creditReview($original) ? 'Account credit confirmation' : 'Account credit note')
            && ($document['reason'] ?? null) === $return->reason
            && count($document['returned_items']) === $lines->count());
        $lines = $lines->keyBy('id'); $originalLines = collect($original['lines'])->keyBy('sale_line_id');
        $gross = $vat = $customerVat = 0; $rates = []; $hasMargin = $hasStandard = false;
        foreach ($document['returned_items'] as $item) {
            $line = $lines->get($item['return_line_id']); $source = $saleLines->get($item['sale_line_id']);
            $frozen = $originalLines->get($item['sale_line_id']);
            $this->ensure($line && $source && $frozen && (int) $line->ra_sale_line_id === (int) $source->id);
            foreach ($frozen as $key => $value) $this->ensure(array_key_exists($key, $item) && $item[$key] === $value);
            $this->ensure(($item['return_quantity'] ?? null) === (int) $line->quantity && (int) $line->quantity > 0
                && (int) $line->quantity <= (int) $source->quantity
                && ($item['return_gross_pence'] ?? null) === (int) $line->amount_pence
                && ($item['return_vat_pence'] ?? null) === (int) $line->vat_pence
                && ($item['credited_gross_pence'] ?? null) === (int) $line->amount_pence
                && ($item['credited_vat_pence'] ?? null) === (int) $line->vat_pence
                && (int) $line->amount_pence >= 0 && (int) $line->amount_pence <= (int) $source->line_pence
                && (int) $line->vat_pence >= 0 && (int) $line->vat_pence <= min((int) $source->vat_pence, (int) $line->amount_pence)
                && $item['gross_pence'] === (int) $source->line_pence && $item['recorded_vat_pence'] === (int) $source->vat_pence
                && $item['quantity'] === (int) $source->quantity && $item['unit_pence'] === (int) $source->unit_pence
                && $item['vat_bps'] === (int) $source->vat_bps);
            $cv = $item['margin'] ? 0 : (int) $line->vat_pence;
            $this->ensure(($item['credited_customer_vat_pence'] ?? null) === $cv
                && ($item['credited_customer_net_pence'] ?? null) === (int) $line->amount_pence - $cv);
            $gross += (int) $line->amount_pence; $vat += (int) $line->vat_pence; $customerVat += $cv;
            if ($item['margin']) $hasMargin = true;
            else {
                $hasStandard = true; $rate = $item['vat_bps'];
                $rates[$rate] ??= ['rate_bps' => $rate, 'gross_pence' => 0, 'net_pence' => 0, 'vat_pence' => 0];
                $rates[$rate]['gross_pence'] += (int) $line->amount_pence;
                $rates[$rate]['net_pence'] += (int) $line->amount_pence - $cv; $rates[$rate]['vat_pence'] += $cv;
            }
        }
        ksort($rates, SORT_NUMERIC);
        $expected = ['gross_pence' => $gross, 'recorded_vat_pence' => $vat,
            'customer_vat_pence' => $hasStandard ? $customerVat : null, 'customer_net_pence' => $hasStandard ? $gross - $customerVat : null,
            'vat_rates' => array_values($rates)];
        $this->ensure($gross === (int) $credit->total_pence && $vat === (int) $credit->vat_pence
            && ($document['has_margin'] ?? null) === $hasMargin
            && ($document['presentation'] ?? null) === ($hasMargin ? ($hasStandard ? 'mixed' : 'margin_only') : 'standard')
            && $this->encode($document['totals'] ?? []) === $this->encode($expected));
    }

    public function eventDocument(int $shopId, int $eventId): array
    {
        $event = DB::table('ra_retail_payment_events')->where('ra_shop_id', $shopId)->where('id', $eventId)->first();
        abort_unless($event, 404);
        $summary = $this->current($shopId, (int) $event->ra_sale_id);
        $verified = $summary['events']->firstWhere('id', $eventId);
        $this->ensure($verified !== null);
        return $verified->document;
    }

    public function creditDocument(int $shopId, int $creditId): array
    {
        $credit = DB::table('ra_retail_account_credits')->where('ra_shop_id', $shopId)->where('id', $creditId)->first();
        abort_unless($credit, 404);
        $summary = $this->current($shopId, (int) $credit->ra_sale_id);
        $verified = $summary['credits']->firstWhere('id', $creditId);
        $this->ensure($verified !== null);
        return $verified->document;
    }

    /** Sale must be locked; reserve money only after an independent goods credit exists. */
    public function reserveRefund(int $shopId, object $return, int $amount): object
    {
        $this->transaction();
        $summary = $this->current($shopId, (int) $return->ra_sale_id, true);
        $this->ensure($summary !== null);
        $credit = $summary['credits']->firstWhere('ra_sale_return_id', $return->id);
        $this->ensure($credit !== null, 'Approve and credit the returned goods before requesting money back.');
        $reserved = $summary['refunds']->where('account_credit_id', $credit->id)
            ->whereIn('status', ['pending', 'completed'])->sum('amount_pence');
        $this->ensure($amount > 0 && $amount <= $summary['available_refund_pence']
            && $amount + (int) $reserved <= (int) $credit->total_pence,
            'The goods credit reduces the unpaid balance first. This request exceeds the money currently due back to the customer.');
        return $credit;
    }

    public function linkRefund(int $shopId, int $refundId, object $credit): void
    {
        $this->transaction();
        $refund = DB::table('ra_sale_refunds')->where('ra_shop_id', $shopId)->where('id', $refundId)->lockForUpdate()->first();
        $this->ensure($refund && $refund->status === 'pending' && (int) $refund->ra_sale_id === (int) $credit->ra_sale_id
            && (int) $refund->ra_sale_return_id === (int) $credit->ra_sale_return_id);
        DB::table('ra_retail_account_refunds')->insert(['ra_retail_payment_account_id' => $credit->ra_retail_payment_account_id,
            'ra_retail_account_credit_id' => $credit->id, 'ra_sale_refund_id' => $refundId,
            'amount_pence' => $refund->amount_pence, 'created_at' => now()]);
        $this->current($shopId, (int) $refund->ra_sale_id, true);
    }
}
