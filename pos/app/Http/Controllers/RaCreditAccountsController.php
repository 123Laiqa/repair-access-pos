<?php

namespace App\Http\Controllers;

use App\Services\RaTradeCredit;
use App\Support\RaRetailMoney;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Trade credit: customers' credit accounts, what they owe, statements and payments received. */
final class RaCreditAccountsController extends Controller
{
    public function __construct(private RaTradeCredit $credit) {}

    private function shop(Request $r, array $roles = ['owner', 'manager', 'cashier']): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed()
            && in_array($u->ra_role, $roles, true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        $shop = (int) $u->ra_shop_id;
        $this->credit->requireOn($shop);
        return $shop;
    }

    private function customer(int $shop, int $id): object
    {
        $c = DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($c, 404);
        return $c;
    }

    private function settings(Request $r): array
    {
        // An empty limit means no limit.
        if ($r->exists('limit') && trim((string) $r->input('limit')) === '') { $r->request->remove('limit'); $r->query->remove('limit'); }
        RaRetailMoney::penceInput($r, 'limit_pence', 'limit');
        return $r->validate(['terms_days' => 'required|integer|in:'.implode(',', config('ra_trade_credit.terms', [7, 14, 30, 60])),
            'limit_pence' => 'nullable|integer|min:0', 'block_when_overdue' => 'sometimes|boolean',
            'enabled' => 'sometimes|boolean', 'note' => 'nullable|string|max:300']);
    }

    public function index(Request $r)
    {
        $shop = $this->shop($r);
        $accounts = $this->credit->accounts($shop);
        $customers = in_array($r->user()->ra_role, RaTradeCredit::MANAGERS, true)
            ? DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNotIn('id', $accounts->pluck('ra_customer_id'))
                ->orderBy('name')->limit(500)->get(['id', 'name', 'phone'])
            : collect();
        $totals = ['owed' => (int) $accounts->sum('owed_pence'), 'overdue' => (int) $accounts->sum('overdue_pence')];
        return view('ra.credit-accounts.index', ['accounts' => $accounts, 'customers' => $customers, 'totals' => $totals,
            'canManage' => in_array($r->user()->ra_role, RaTradeCredit::MANAGERS, true), 'terms' => config('ra_trade_credit.terms')]);
    }

    public function store(Request $r)
    {
        $shop = $this->shop($r, RaTradeCredit::MANAGERS);
        $data = $this->settings($r) + $r->validate(['customer_id' => 'required|integer']);
        $this->customer($shop, (int) $data['customer_id']);
        $data['block_when_overdue'] = $r->boolean('block_when_overdue');
        $this->credit->save($shop, (int) $data['customer_id'], (int) $r->user()->id, $data);
        return redirect()->route('ra.credit-accounts.show', $data['customer_id'])->with('message', 'Credit account opened.');
    }

    public function show(Request $r, int $customer)
    {
        $shop = $this->shop($r);
        $c = $this->customer($shop, $customer);
        $account = $this->credit->account($shop, $customer);
        abort_unless($account, 404);
        return response()->view('ra.credit-accounts.show', ['customer' => $c, 'account' => $account,
            'invoices' => $this->credit->invoices($shop, $customer), 'position' => $this->credit->position($shop, $customer),
            'receipts' => DB::table('ra_credit_receipts')->where('ra_shop_id', $shop)->where('ra_customer_id', $customer)->orderByDesc('id')->limit(50)->get(),
            'canManage' => in_array($r->user()->ra_role, RaTradeCredit::MANAGERS, true), 'terms' => config('ra_trade_credit.terms'),
            'paymentToken' => (string) Str::uuid(), 'recording' => (bool) config('ra_financial.actions_enabled', false)])
            ->header('Cache-Control', 'no-store, private');
    }

    public function update(Request $r, int $customer)
    {
        $shop = $this->shop($r, RaTradeCredit::MANAGERS);
        $this->customer($shop, $customer);
        abort_unless($this->credit->account($shop, $customer), 404);
        $data = $this->settings($r);
        $data['block_when_overdue'] = $r->boolean('block_when_overdue');
        $data['enabled'] = $r->boolean('enabled');
        $this->credit->save($shop, $customer, (int) $r->user()->id, $data);
        return redirect()->route('ra.credit-accounts.show', $customer)->with('message', 'Credit account updated.');
    }

    public function receive(Request $r, int $customer)
    {
        $shop = $this->shop($r);
        $this->customer($shop, $customer);
        RaRetailMoney::penceInput($r, 'amount_pence', 'amount');
        $data = $r->validate(['payment_token' => 'required|uuid', 'amount_pence' => 'required|integer|min:1',
            'method' => 'required|in:'.implode(',', RaTradeCredit::METHODS), 'reference' => 'nullable|string|max:160',
            'confirmed_received' => 'required|accepted']);
        $receipt = $this->credit->receive($shop, $customer, (int) $r->user()->id, $data['payment_token'], $data['method'],
            (int) $data['amount_pence'], trim((string) ($data['reference'] ?? '')) ?: null);
        if ($r->expectsJson()) return response()->json(['receipt_id' => (int) $receipt->id,
            'allocations' => json_decode($receipt->allocations, true), 'external_transfer_performed' => false]);
        return redirect()->route('ra.credit-accounts.show', $customer)
            ->with('message', '£'.number_format($receipt->amount_pence / 100, 2).' recorded against the oldest invoices first.');
    }

    public function statement(Request $r, int $customer)
    {
        $shop = $this->shop($r);
        $c = $this->customer($shop, $customer);
        $account = $this->credit->account($shop, $customer);
        abort_unless($account, 404);
        return response()->view('ra.credit-accounts.statement', ['customer' => $c, 'account' => $account,
            'lines' => $this->credit->statement($shop, $customer), 'position' => $this->credit->position($shop, $customer),
            'shop' => DB::table('ra_shops')->where('id', $shop)->first()])->header('Cache-Control', 'no-store, private');
    }

    public function agedDebt(Request $r)
    {
        $shop = $this->shop($r, RaTradeCredit::MANAGERS);
        $report = $this->credit->agedDebt($shop);
        if ($r->query('format') === 'csv') {
            $out = [['Customer', 'Not yet due', '1-30 days', '31-60 days', '61-90 days', 'Over 90 days', 'Total']];
            foreach ([...$report['rows'], ['name' => 'Total'] + $report['totals']] as $row) {
                $out[] = [$row['name'], ...array_map(fn ($k) => number_format($row[$k] / 100, 2, '.', ''), ['current', '1_30', '31_60', '61_90', '90_plus', 'total'])];
            }
            return $this->csv('aged-debt-'.now()->format('Y-m-d').'.csv', $out);
        }
        return view('ra.credit-accounts.aged', ['report' => $report]);
    }

    public function ledger(Request $r)
    {
        $shop = $this->shop($r, RaTradeCredit::MANAGERS);
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $ledger = $this->credit->ledger($shop, $d['from'] ?? now()->startOfMonth()->toDateString(), $d['to'] ?? now()->toDateString());
        if ($r->query('format') === 'csv') {
            $out = [['Date', 'Customer', 'Type', 'Reference', 'Due', 'Debit', 'Credit']];
            $out[] = [$ledger['from'], '', 'Opening balance', '', '', number_format($ledger['opening_pence'] / 100, 2, '.', ''), ''];
            foreach ($ledger['lines'] as $l) {
                $out[] = [substr($l['date'], 0, 10), $l['name'], $l['type'], $l['ref'], $l['due_on'] ?? '',
                    $l['debit'] ? number_format($l['debit'] / 100, 2, '.', '') : '', $l['credit'] ? number_format($l['credit'] / 100, 2, '.', '') : ''];
            }
            $out[] = [$ledger['to'], '', 'Closing balance', '', '', number_format($ledger['closing_pence'] / 100, 2, '.', ''), ''];
            return $this->csv('sales-ledger-'.$ledger['from'].'-to-'.$ledger['to'].'.csv', $out);
        }
        return view('ra.credit-accounts.ledger', ['ledger' => $ledger]);
    }

    private function csv(string $name, array $rows)
    {
        return response()->streamDownload(function () use ($rows) {
            $h = fopen('php://output', 'w');
            // Cells that start with a formula character are prefixed so spreadsheets show them as text.
            foreach ($rows as $row) fputcsv($h, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) && !is_numeric($v) ? "'".$v : $v, $row));
            fclose($h);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
