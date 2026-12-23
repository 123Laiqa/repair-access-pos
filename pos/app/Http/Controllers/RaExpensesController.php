<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Services\RaStaffHours;
use App\Services\Reports\RaExpenses as X;
use App\Services\Reports\RaShopReports;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Expenses: record, list and remove what the shop spends. Owners see everything; managers see their branches. */
class RaExpensesController extends Controller
{
    public function __construct(private RaGiftCards $access) {}

    private function actor(Request $r): array
    {
        [$shop, $ids] = $this->access->actor($r->user(), ['owner', 'manager']);
        abort_unless(X::enabled($shop), 403, 'Expenses are switched off for this shop.');
        return [$shop, DB::table('ra_branches')->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all()];
    }

    public function index(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $owner = $r->user()->ra_role === 'owner';
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'category' => 'nullable|integer', 'cash' => 'nullable|integer']);
        $month = RaShopReports::chips()['This month'];
        $from = $d['from'] ?? $month[0]; $to = max($from, $d['to'] ?? $month[1]);
        $q = X::query($shop, $from, $to, $owner ? null : array_keys($branches))->when($d['category'] ?? null, fn ($q, $c) => $q->where('e.ra_expense_category_id', $c));
        $outs = X::cashOuts($shop, array_keys($branches));
        return view('ra.reports.expenses', ['branches' => $branches, 'owner' => $owner, 'from' => $from, 'to' => $to, 'chips' => RaShopReports::chips(), 'category' => (int) ($d['category'] ?? 0),
            'categories' => X::categories($shop), 'all' => X::categories($shop, true), 'total' => (int) (clone $q)->sum('e.total_pence'), 'outs' => $outs, 'picked' => $outs->firstWhere('id', (int) ($d['cash'] ?? 0)),
            'rows' => $q->leftJoin('users as u', 'u.id', '=', 'e.created_by')->orderByDesc('e.spent_on')->orderByDesc('e.id')->select(['e.*', 'c.name as category', 'b.name as branch', 'u.name as person'])->paginate(50)->withQueryString()]);
    }

    public function add(Request $r)
    {
        [, $branches] = $this->actor($r);
        $money = 'regex:/^\d{1,7}(\.\d{1,2})?$/';
        $d = $r->validate(['cash_entry_id' => 'nullable|integer', 'branch_id' => 'nullable|integer', 'category_id' => 'required|integer', 'paid_to' => 'required|string|max:120', 'note' => 'nullable|string|max:300',
            'spent_on' => ['required_without:cash_entry_id', 'nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.CarbonImmutable::now(RaStaffHours::TZ)->toDateString()],
            'total' => ['required_without:cash_entry_id', 'nullable', $money], 'vat' => ['nullable', $money], 'method' => ['required_without:cash_entry_id', 'nullable', Rule::in(array_keys(X::METHODS))], 'reference' => 'nullable|string|max:80', 'request_key' => 'required|uuid'],
            ['total.regex' => 'Enter an amount such as 24.99.', 'vat.regex' => 'Enter an amount such as 4.17.', 'spent_on.before_or_equal' => 'The date is in the future.', 'total.required_without' => 'Enter the amount spent.']);
        $p = fn ($v) => (int) round(((float) ($v ?? 0)) * 100);
        X::add($r->user(), array_keys($branches), ['total_pence' => $p($d['total'] ?? 0), 'vat_pence' => $p($d['vat'] ?? 0)] + $d);
        return redirect()->route('ra.expenses')->with('message', 'Expense saved.');
    }

    public function remove(Request $r, int $expense)
    {
        [, $branches] = $this->actor($r);
        X::remove($r->user(), array_keys($branches), $expense);
        return redirect()->route('ra.expenses')->with('message', 'Expense removed.');
    }

    public function category(Request $r, ?int $category = null)
    {
        $this->actor($r);
        abort_unless($r->user()->ra_role === 'owner', 403);
        $d = $r->validate(['name' => 'required|string|max:60', 'active' => 'nullable|boolean']);
        X::saveCategory($r->user(), $category, $d['name'], $category ? $r->boolean('active') : true);
        return redirect()->to(route('ra.expenses').'#categories')->with('message', 'Category saved.');
    }
}
