<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Trade credit: approved customers buy now and pay later.
 *
 * A sale on account is an ordinary split-payment sale with the whole total left as a balance due, so the
 * existing payment account (RaRetailTenderService) stays the single source of truth for what is owed,
 * paid, credited and refunded. This service adds the customer's terms and limit, the due date of each
 * invoice, ageing, statements and spreading one payment across a customer's oldest invoices.
 */
final class RaTradeCredit
{
    public const MANAGERS = ['owner', 'manager'];
    public const METHODS = ['cash', 'card_recorded', 'bank_transfer_recorded'];

    public function __construct(private RaRetailTenderService $tenders) {}

    public function enabled(int $shop): bool
    {
        return (bool) config('ra_trade_credit.enabled', false) && RaShopFeatures::allows($shop, 'trade-credit');
    }

    public function requireOn(int $shop): void
    {
        if (!$this->enabled($shop)) throw new HttpException(403, 'Trade credit is switched off for this shop.');
    }

    public function account(int $shop, int $customer, bool $lock = false): ?object
    {
        return DB::table('ra_credit_accounts')->where('ra_shop_id', $shop)->where('ra_customer_id', $customer)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    /** Create or change a customer's credit account (owner or manager). */
    public function save(int $shop, int $customer, int $actor, array $data): object
    {
        abort_unless(DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->exists(), 404);
        $terms = (int) ($data['terms_days'] ?? config('ra_trade_credit.default_terms', 30));
        if (!in_array($terms, config('ra_trade_credit.terms', [7, 14, 30, 60]), true)) {
            throw ValidationException::withMessages(['terms_days' => 'Choose 7, 14, 30 or 60 days.']);
        }
        $limit = $data['limit_pence'] ?? null;
        if ($limit !== null && ($limit < 0 || $limit > (int) config('ra_trade_credit.max_limit_pence'))) {
            throw ValidationException::withMessages(['limit' => 'Enter a credit limit up to £1,000,000, or leave it empty for no limit.']);
        }
        $row = ['enabled' => (bool) ($data['enabled'] ?? true), 'terms_days' => $terms, 'limit_pence' => $limit,
            'block_when_overdue' => (bool) ($data['block_when_overdue'] ?? true),
            'note' => trim((string) ($data['note'] ?? '')) ?: null, 'updated_by' => $actor, 'updated_at' => now()];
        DB::table('ra_credit_accounts')->updateOrInsert(['ra_shop_id' => $shop, 'ra_customer_id' => $customer],
            $row + ['created_at' => now()]);
        $this->audit($shop, $actor, 'trade_credit.account_saved', ['customer_id' => $customer] + $row);
        return $this->account($shop, $customer);
    }

    /** Each invoice on account with what is still owed on it, oldest first. */
    public function invoices(int $shop, int $customer, bool $openOnly = false): Collection
    {
        $today = now()->startOfDay();
        return DB::table('ra_credit_invoices')->where('ra_shop_id', $shop)->where('ra_customer_id', $customer)
            ->orderBy('due_on')->orderBy('id')->get()
            ->map(function ($inv) use ($shop, $today) {
                $summary = $this->tenders->current($shop, (int) $inv->ra_sale_id);
                $inv->paid_pence = $summary ? (int) $summary['paid_pence'] : 0;
                $inv->credited_pence = $summary ? (int) $summary['credited_pence'] : 0;
                $inv->balance_pence = $summary ? (int) $summary['balance_due_pence'] : 0;
                $inv->days_overdue = $inv->balance_pence > 0 ? max(0, (int) \Carbon\Carbon::parse($inv->due_on)->diffInDays($today, false)) : 0;
                $inv->overdue = $inv->days_overdue > 0;
                return $inv;
            })
            ->when($openOnly, fn ($c) => $c->filter(fn ($i) => $i->balance_pence > 0)->values());
    }

    /** Owed, overdue and ageing buckets for one customer. */
    public function position(int $shop, int $customer): array
    {
        $buckets = ['current' => 0, '1_30' => 0, '31_60' => 0, '60_plus' => 0];
        $owed = 0; $overdue = 0;
        foreach ($this->invoices($shop, $customer, true) as $inv) {
            $owed += $inv->balance_pence;
            $d = $inv->days_overdue;
            $key = $d === 0 ? 'current' : ($d <= 30 ? '1_30' : ($d <= 60 ? '31_60' : '60_plus'));
            $buckets[$key] += $inv->balance_pence;
            if ($d > 0) $overdue += $inv->balance_pence;
        }
        return ['owed_pence' => $owed, 'overdue_pence' => $overdue, 'ageing' => $buckets];
    }

    /** Can this customer take $total on account now? Throws a validation message when not. */
    public function assertCanSell(int $shop, ?int $customer, int $total): object
    {
        $this->requireOn($shop);
        if (!$customer) throw ValidationException::withMessages(['customer_id' => 'Choose the customer to sell on account.']);
        $account = $this->account($shop, $customer, true);
        if (!$account || !$account->enabled) {
            throw ValidationException::withMessages(['payment_method' => 'This customer has no trade credit account. An owner or manager can open one in Credit accounts.']);
        }
        $pos = $this->position($shop, $customer);
        if ($account->block_when_overdue && $pos['overdue_pence'] > 0) {
            throw ValidationException::withMessages(['payment_method' => 'This customer has £'.number_format($pos['overdue_pence'] / 100, 2).' overdue. Take a payment before selling more on account.']);
        }
        if ($account->limit_pence !== null && $pos['owed_pence'] + $total > (int) $account->limit_pence) {
            $left = max(0, (int) $account->limit_pence - $pos['owed_pence']);
            throw ValidationException::withMessages(['payment_method' => 'This sale would go over the customer\'s credit limit. Credit left: £'.number_format($left / 100, 2).'.']);
        }
        return $account;
    }

    public function recordInvoice(int $shop, int $customer, int $sale, int $total, int $actor, object $account): void
    {
        DB::table('ra_credit_invoices')->insert(['ra_shop_id' => $shop, 'ra_customer_id' => $customer, 'ra_sale_id' => $sale,
            'terms_days' => (int) $account->terms_days, 'issued_at' => now(), 'due_on' => now()->addDays((int) $account->terms_days)->toDateString(),
            'total_pence' => $total, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Take one payment from a customer and spread it over their open invoices, oldest due first. Each part is
     * recorded on that invoice's own payment account. Repeating the same request key returns the first result.
     */
    public function receive(int $shop, int $customer, int $actor, string $requestKey, string $method, int $amount, ?string $reference): object
    {
        $this->requireOn($shop);
        abort_unless(config('ra_financial.actions_enabled', false), 403, 'Financial recording actions are currently disabled.');
        if (!in_array($method, self::METHODS, true)) throw ValidationException::withMessages(['method' => 'Choose cash, card or bank transfer.']);
        if ($amount < 1) throw ValidationException::withMessages(['amount' => 'Enter the amount received.']);
        return DB::transaction(function () use ($shop, $customer, $actor, $requestKey, $method, $amount, $reference) {
            $existing = DB::table('ra_credit_receipts')->where('ra_shop_id', $shop)->where('request_key', $requestKey)->first();
            if ($existing) {
                if ((int) $existing->ra_customer_id !== $customer || (int) $existing->amount_pence !== $amount || $existing->method !== $method) {
                    throw ValidationException::withMessages(['amount' => 'This payment form was already used for different details. Refresh and try again.']);
                }
                return $existing;
            }
            abort_unless($this->account($shop, $customer, true), 404);
            $open = $this->invoices($shop, $customer, true);
            $owed = (int) $open->sum('balance_pence');
            if ($owed < 1) throw ValidationException::withMessages(['amount' => 'This customer owes nothing on account.']);
            if ($amount > $owed) throw ValidationException::withMessages(['amount' => 'That is more than the £'.number_format($owed / 100, 2).' owed. Enter £'.number_format($owed / 100, 2).' or less.']);
            $left = $amount; $allocations = [];
            foreach ($open as $inv) {
                if ($left < 1) break;
                $part = min($left, $inv->balance_pence);
                $key = $this->partKey($requestKey, (int) $inv->ra_sale_id);
                $amountText = intdiv($part, 100).'.'.str_pad((string) ($part % 100), 2, '0', STR_PAD_LEFT);
                $normalized = $this->tenders->normalize([['method' => $method, 'amount' => $amountText, 'reference' => $reference]]);
                $eventId = $this->tenders->recordPayment($shop, (int) $inv->ra_sale_id, $actor, $key, $normalized);
                $allocations[] = ['sale_id' => (int) $inv->ra_sale_id, 'amount_pence' => $part, 'payment_event_id' => $eventId];
                $left -= $part;
            }
            $id = DB::table('ra_credit_receipts')->insertGetId(['ra_shop_id' => $shop, 'ra_customer_id' => $customer,
                'request_key' => $requestKey, 'method' => $method, 'amount_pence' => $amount, 'reference' => $reference,
                'allocations' => json_encode($allocations), 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($shop, $actor, 'trade_credit.payment_received', ['customer_id' => $customer, 'amount_pence' => $amount, 'allocations' => $allocations]);
            return DB::table('ra_credit_receipts')->where('id', $id)->first();
        }, 3);
    }

    /** A stable UUID per (payment, invoice) so a retried part maps to the same payment event. */
    private function partKey(string $requestKey, int $saleId): string
    {
        $h = hash('sha256', $requestKey.'|'.$saleId);
        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }

    /** Customers with an account, with owed and overdue totals. */
    public function accounts(int $shop): Collection
    {
        return DB::table('ra_credit_accounts as a')->join('ra_customers as c', function ($j) {
            $j->on('c.id', '=', 'a.ra_customer_id')->on('c.ra_shop_id', '=', 'a.ra_shop_id');
        })->where('a.ra_shop_id', $shop)->orderBy('c.name')
            ->get(['a.*', 'c.name', 'c.phone', 'c.email'])
            ->map(function ($a) use ($shop) {
                foreach ($this->position($shop, (int) $a->ra_customer_id) as $k => $v) $a->{$k} = $v;
                return $a;
            });
    }

    /** Statement lines: invoices and payments in date order with a running balance. */
    public function statement(int $shop, int $customer): array
    {
        $lines = [];
        foreach ($this->invoices($shop, $customer) as $inv) {
            $lines[] = ['date' => (string) $inv->issued_at, 'type' => 'Invoice', 'ref' => 'Sale #'.$inv->ra_sale_id,
                'due_on' => $inv->due_on, 'debit' => (int) $inv->total_pence, 'credit' => 0];
            if ($inv->credited_pence > 0) {
                $lines[] = ['date' => (string) $inv->issued_at, 'type' => 'Return credit', 'ref' => 'Sale #'.$inv->ra_sale_id,
                    'due_on' => null, 'debit' => 0, 'credit' => (int) $inv->credited_pence];
            }
            $events = DB::table('ra_retail_payment_events')->where('ra_shop_id', $shop)->where('ra_sale_id', $inv->ra_sale_id)
                ->where('event_kind', 'collection')->where('status', 'recorded')->orderBy('id')->get();
            foreach ($events as $e) {
                $lines[] = ['date' => (string) $e->created_at, 'type' => 'Payment', 'ref' => 'Sale #'.$inv->ra_sale_id,
                    'due_on' => null, 'debit' => 0, 'credit' => (int) $e->applied_pence];
            }
        }
        usort($lines, fn ($a, $b) => strcmp($a['date'], $b['date']));
        $running = 0;
        foreach ($lines as &$l) { $running += $l['debit'] - $l['credit']; $l['balance'] = $running; }
        unset($l);
        return $lines;
    }

    /** Aged debt: what each customer owes by days overdue (not yet due, 1-30, 31-60, 61-90, over 90). */
    public function agedDebt(int $shop): array
    {
        $blank = ['current' => 0, '1_30' => 0, '31_60' => 0, '61_90' => 0, '90_plus' => 0, 'total' => 0];
        $rows = []; $totals = $blank;
        foreach ($this->accounts($shop) as $a) {
            $row = $blank;
            foreach ($this->invoices($shop, (int) $a->ra_customer_id, true) as $inv) {
                $d = $inv->days_overdue;
                $key = $d === 0 ? 'current' : ($d <= 30 ? '1_30' : ($d <= 60 ? '31_60' : ($d <= 90 ? '61_90' : '90_plus')));
                $row[$key] += $inv->balance_pence;
                $row['total'] += $inv->balance_pence;
            }
            if ($row['total'] === 0) continue;
            foreach ($row as $k => $v) $totals[$k] += $v;
            $rows[] = ['customer_id' => (int) $a->ra_customer_id, 'name' => $a->name] + $row;
        }
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);
        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * Sales ledger for a period: every invoice, return credit and payment on account across customers, with the
     * trade debtors balance at the start and end (the figure that goes on the balance sheet).
     */
    public function ledger(int $shop, string $from, string $to): array
    {
        $start = \Carbon\Carbon::parse($from)->startOfDay()->toDateTimeString();
        $end = \Carbon\Carbon::parse($to)->endOfDay()->toDateTimeString();
        $opening = 0; $lines = [];
        $sum = ['invoiced' => 0, 'credited' => 0, 'received' => 0];
        foreach ($this->accounts($shop) as $a) {
            foreach ($this->statement($shop, (int) $a->ra_customer_id) as $l) {
                if ($l['date'] < $start) { $opening += $l['debit'] - $l['credit']; continue; }
                if ($l['date'] > $end) continue;
                $lines[] = $l + ['customer_id' => (int) $a->ra_customer_id, 'name' => $a->name];
                if ($l['type'] === 'Invoice') $sum['invoiced'] += $l['debit'];
                elseif ($l['type'] === 'Return credit') $sum['credited'] += $l['credit'];
                else $sum['received'] += $l['credit'];
            }
        }
        usort($lines, fn ($a, $b) => strcmp($a['date'], $b['date']) ?: $a['customer_id'] <=> $b['customer_id']);
        return ['from' => $from, 'to' => $to, 'opening_pence' => $opening, 'lines' => $lines] + $sum
            + ['closing_pence' => $opening + $sum['invoiced'] - $sum['credited'] - $sum['received']];
    }

    /** Small lookup for the staff phone app: what a customer may still buy on account. */
    public function lookup(int $shop, string $q): array
    {
        $q = trim($q);
        return $this->accounts($shop)->filter(fn ($a) => $q === '' || str_contains(strtolower($a->name.' '.$a->phone), strtolower($q)))
            ->take(25)->map(fn ($a) => ['customer_id' => (int) $a->ra_customer_id, 'name' => $a->name, 'enabled' => (bool) $a->enabled,
                'terms_days' => (int) $a->terms_days, 'owed_pence' => $a->owed_pence, 'overdue_pence' => $a->overdue_pence,
                'limit_pence' => $a->limit_pence === null ? null : (int) $a->limit_pence,
                'credit_left_pence' => $a->limit_pence === null ? null : max(0, (int) $a->limit_pence - $a->owed_pence),
                'can_sell' => (bool) $a->enabled && !($a->block_when_overdue && $a->overdue_pence > 0)
                    && ($a->limit_pence === null || $a->owed_pence < (int) $a->limit_pence)])->values()->all();
    }

    private function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
