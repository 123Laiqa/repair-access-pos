<?php

namespace App\Http\Controllers;

use App\Services\Customers\RaStoreCredit as C;
use App\Services\RaGiftCards;
use App\Support\RaRetailMoney;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Who has store credit, one customer's history, and adding or taking off credit (owners and managers). */
class RaStoreCreditController extends Controller
{
    public function __construct(private RaGiftCards $access) {}

    private function actor(Request $r, array $roles = ['owner', 'manager', 'cashier']): array
    {
        [$shop, $branches] = $this->access->actor($r->user(), $roles);
        abort_unless(C::enabled($shop), 403, 'Store credit is switched off for this shop.');
        return [$shop, $branches];
    }

    private function customer(int $shop, int $id): object
    {
        return DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->where('id', $id)->first(['id', 'name', 'phone', 'email']) ?? abort(404);
    }

    public function index(Request $r)
    {
        [$shop] = $this->actor($r);
        $q = trim((string) ($r->validate(['q' => 'nullable|string|max:160'])['q'] ?? ''));
        $held = DB::table('ra_gift_cards')->where('ra_shop_id', $shop)->where('kind', 'credit')->where('status', 'active');
        $total = (clone $held)->sum('balance_pence');
        $rows = DB::table('ra_customers as c')->where('c.ra_shop_id', $shop)->whereNull('c.merged_into_id')
            ->leftJoinSub((clone $held)->groupBy('ra_customer_id')->selectRaw('ra_customer_id, SUM(balance_pence) p, MAX(updated_at) at'), 'h', 'h.ra_customer_id', '=', 'c.id')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('c.name', 'like', "%$q%")->orWhere('c.phone', 'like', "%$q%")->orWhere('c.email', 'like', "%$q%")), fn ($w) => $w->where('h.p', '>', 0))
            ->orderByDesc('h.p')->orderBy('c.name')->select(['c.id', 'c.name', 'c.phone', 'c.email', 'h.p', 'h.at'])->paginate(25)->withQueryString();
        return view('ra.customer-tools.credit', ['rows' => $rows, 'q' => $q, 'total' => (int) $total, 'holders' => (clone $held)->where('balance_pence', '>', 0)->distinct()->count('ra_customer_id')]);
    }

    public function balance(Request $r)
    {
        [$shop] = $this->actor($r);
        $c = $this->customer($shop, (int) $r->validate(['customer' => 'required|integer'])['customer']);
        return response()->json(['pence' => C::balance($shop, (int) $c->id)])->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $r, int $customer)
    {
        [$shop, $branches] = $this->actor($r);
        $c = $this->customer($shop, $customer);
        $entries = DB::table('ra_gift_card_entries as e')->join('ra_gift_cards as g', 'g.id', '=', 'e.ra_gift_card_id')->leftJoin('users as u', 'u.id', '=', 'e.actor_id')->where('g.ra_shop_id', $shop)->where('g.kind', 'credit')->where('g.ra_customer_id', $customer)
            ->whereRaw("e.idempotency_key NOT LIKE 'move:%'")->orderByDesc('e.id')->select(['e.*', 'u.name as by_name'])->paginate(25);
        return view('ra.customer-tools.credit_customer', ['c' => $c, 'entries' => $entries, 'balance' => C::balance($shop, $customer), 'key' => (string) Str::uuid(),
            'branches' => DB::table('ra_branches')->whereIn('id', $branches)->orderBy('name')->pluck('name', 'id'), 'manage' => in_array($r->user()->ra_role, ['owner', 'manager'], true)]);
    }

    public function change(Request $r, int $customer)
    {
        [$shop, $branches] = $this->actor($r, ['owner', 'manager']);
        $this->customer($shop, $customer);
        RaRetailMoney::penceInput($r, 'pence', 'amount');
        $d = $r->validate(['pence' => 'required|integer|min:1|max:'.C::MAX_PENCE, 'way' => 'required|in:add,take', 'note' => 'required|string|min:3|max:200', 'branch_id' => 'required|integer', 'key' => 'required|uuid'],
            ['note.*' => 'Say why, in a few words.', 'pence.*' => 'Enter an amount up to £'.number_format(C::MAX_PENCE / 100).'.']);
        abort_unless($branches->contains((int) $d['branch_id']), 403);
        $now = C::change($shop, $customer, (int) $d['branch_id'], $d['way'] === 'add' ? (int) $d['pence'] : -(int) $d['pence'], trim($d['note']), 'manual-credit:'.$d['key'], (int) $r->user()->id);
        return redirect()->route('ra.store-credit.show', $customer)->with('message', 'Saved. They now have £'.number_format($now / 100, 2).' of store credit.');
    }
}
