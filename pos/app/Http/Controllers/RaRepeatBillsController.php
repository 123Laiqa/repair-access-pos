<?php

namespace App\Http\Controllers;

use App\Services\Customers\RaCustomerGroups;
use App\Services\Customers\RaRepeatBills as R;
use App\Services\RaCheckoutDrafts;
use App\Services\RaGiftCards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Repeat bills: what is due, the list, and a new one. Owners and managers set them up; cashiers can take the payment. */
class RaRepeatBillsController extends Controller
{
    public function __construct(private RaGiftCards $access) {}

    private function actor(Request $r, array $roles = ['owner', 'manager', 'cashier']): array
    {
        [$shop, $ids] = $this->access->actor($r->user(), $roles);
        abort_unless(R::enabled($shop), 403, 'Repeat bills are switched off for this shop.');
        return [$shop, DB::table('ra_branches')->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all()];
    }

    private function runs(int $shop, array $branches)
    {
        return DB::table('ra_repeat_bill_runs as r')->join('ra_repeat_bills as b', 'b.id', '=', 'r.ra_repeat_bill_id')->join('ra_customers as c', 'c.id', '=', 'b.ra_customer_id')
            ->leftJoin('ra_checkout_drafts as d', 'd.id', '=', 'r.ra_checkout_draft_id')->where('b.ra_shop_id', $shop)->whereIn('b.ra_branch_id', array_keys($branches))
            ->select(['r.id', 'r.due_on', 'r.ra_checkout_draft_id', 'b.name', 'b.total_pence', 'b.ra_branch_id', 'c.name as customer', 'd.status', 'd.ra_sale_id']);
    }

    public function index(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        return view('ra.customer-tools.bills', ['branches' => $branches, 'manage' => $r->user()->ra_role !== 'cashier',
            'due' => $this->runs($shop, $branches)->where('d.status', 'open')->orderBy('r.due_on')->orderBy('r.id')->limit(200)->get(),
            'past' => $this->runs($shop, $branches)->where(fn ($q) => $q->where('d.status', '!=', 'open')->orWhereNull('d.status'))->orderByDesc('r.id')->limit(20)->get(),
            'bills' => DB::table('ra_repeat_bills as b')->join('ra_customers as c', 'c.id', '=', 'b.ra_customer_id')->where('b.ra_shop_id', $shop)->whereIn('b.ra_branch_id', array_keys($branches))->orderByDesc('b.active')->orderBy('b.next_on')->select(['b.*', 'c.name as customer'])->paginate(25)]);
    }

    public function form(Request $r)
    {
        [$shop, $branches] = $this->actor($r, ['owner', 'manager']);
        return view('ra.customer-tools.bill_form', ['branches' => $branches, 'key' => (string) Str::uuid(), 'today' => now('Europe/London')->toDateString(),
            'customers' => DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->whereNull('erased_at')->orderBy('name')->limit(2000)->get(['id', 'name', 'phone'])]);
    }

    public function store(Request $r)
    {
        [$shop, $branches] = $this->actor($r, ['owner', 'manager']);
        $today = now('Europe/London')->toDateString();
        $r->merge(['items' => array_values(array_filter((array) $r->input('items'), fn ($i) => is_array($i) && trim(($i['name'] ?? '').($i['price'] ?? '')) !== ''))]);
        $d = $r->validate(['branch_id' => ['required', Rule::in(array_keys($branches))], 'customer_id' => 'required|integer', 'name' => 'required|string|max:80', 'every' => ['required', Rule::in(array_keys(R::EVERY))],
            'starts_on' => 'required|date_format:Y-m-d|after_or_equal:'.$today.'|before:'.now()->addYears(2)->toDateString(), 'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on', 'key' => 'required|uuid',
            'items' => 'required|array|min:1|max:10', 'items.*.name' => 'required|string|max:160', 'items.*.quantity' => 'required|integer|min:1|max:100', 'items.*.price' => ['required', 'regex:/^\d{1,6}(\.\d{1,2})?$/'], 'items.*.vat' => 'required|in:2000,500,0'],
            ['items.required' => 'Add at least one line.', 'items.*.name.required' => 'Say what each line is for.', 'items.*.price.*' => 'Enter each price like 25 or 25.00.', 'starts_on.after_or_equal' => 'Choose today or a later day.']);
        if (!DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->where('id', $d['customer_id'])->exists()) throw ValidationException::withMessages(['customer_id' => 'Choose the customer.']);
        $items = array_map(fn ($i) => ['name' => trim($i['name']), 'quantity' => (int) $i['quantity'], 'price_pence' => (int) round((float) $i['price'] * 100), 'vat_bps' => (int) $i['vat']], $d['items']);
        $total = array_sum(array_map(fn ($i) => $i['quantity'] * $i['price_pence'], $items));
        if ($total < 1) throw ValidationException::withMessages(['items' => 'The total must be more than £0.']);
        $new = DB::table('ra_repeat_bills')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_branch_id' => $d['branch_id'], 'ra_customer_id' => $d['customer_id'], 'name' => trim($d['name']), 'items' => json_encode($items), 'total_pence' => $total,
            'every' => $d['every'], 'starts_on' => $d['starts_on'], 'next_on' => $d['starts_on'], 'ends_on' => $d['ends_on'] ?? null, 'created_by' => $r->user()->id, 'request_key' => $d['key'], 'created_at' => now(), 'updated_at' => now()]);
        if ($new) RaCustomerGroups::audit($shop, (int) $r->user()->id, 'repeat_bill.created', ['name' => trim($d['name']), 'customer_id' => (int) $d['customer_id'], 'total_pence' => $total, 'every' => $d['every']]);
        if ($d['starts_on'] === $today) R::run($today);
        return redirect()->route('ra.repeat-bills')->with('message', 'Repeat bill saved. Nothing is charged by itself: it shows here when it is due.');
    }

    public function active(Request $r, int $id)
    {
        [$shop, $branches] = $this->actor($r, ['owner', 'manager']);
        $on = $r->boolean('on');
        $b = DB::table('ra_repeat_bills')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->where('id', $id)->first() ?? abort(404);
        $row = ['active' => $on, 'updated_at' => now()];
        if ($on) { // carry on from today: bills missed while it was stopped are not made
            $today = now('Europe/London')->toDateString();
            for ($n = (int) $b->made, $next = (string) $b->next_on; $next < $today && $n < 5000;) $next = R::date((string) $b->starts_on, $b->every, ++$n);
            if ($b->ends_on && $next > (string) $b->ends_on) return back()->withErrors(['on' => 'This bill has passed its last date. Make a new one.']);
            $row += ['made' => $n, 'next_on' => $next];
        }
        DB::table('ra_repeat_bills')->where('id', $id)->update($row);
        RaCustomerGroups::audit($shop, (int) $r->user()->id, $on ? 'repeat_bill.started' : 'repeat_bill.stopped', ['bill_id' => $id]);
        return back()->with('message', $on ? 'Started again.' : 'Stopped. Bills already due stay in the list.');
    }

    private function due(Request $r, int $run): object
    {
        [$shop, $branches] = $this->actor($r);
        $x = $this->runs($shop, $branches)->where('r.id', $run)->first();
        abort_unless($x, 404);
        abort_unless($x->status === 'open', 409, 'This bill was already taken or skipped.');
        return $x;
    }

    /** Hand the ready basket to whoever is at the till now, then open it there. */
    public function take(Request $r, int $run)
    {
        $x = $this->due($r, $run);
        DB::table('ra_checkout_drafts')->where('id', $x->ra_checkout_draft_id)->where('status', 'open')->update(['user_id' => $r->user()->id]);
        return redirect()->route('ra.checkout', ['draft' => $x->ra_checkout_draft_id]);
    }

    public function skip(Request $r, int $run)
    {
        $x = $this->due($r, $run);
        abort_if($r->user()->ra_role === 'cashier', 403);
        DB::table('ra_checkout_drafts')->where('id', $x->ra_checkout_draft_id)->where('status', 'open')->update(['user_id' => $r->user()->id]);
        app(RaCheckoutDrafts::class)->discard($r->user(), (int) $r->user()->ra_shop_id, (int) $x->ra_checkout_draft_id);
        return back()->with('message', 'Skipped this time.');
    }
}
