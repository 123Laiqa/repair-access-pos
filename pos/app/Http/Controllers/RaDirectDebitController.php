<?php

namespace App\Http\Controllers;

use App\Services\RaDirectDebit;
use App\Services\RaTradeCommission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Shop owner's "How you pay" (Direct Debit first, card as backup) and Super Admin's Direct Debit overview. */
class RaDirectDebitController extends Controller
{
    private function owner(Request $r): int
    {
        abort_unless(RaDirectDebit::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id, 403);
        return (int) $u->ra_shop_id;
    }

    public function show(Request $r)
    {
        $shop = $this->owner($r);
        if ($ref = $r->query('ref')) app(RaDirectDebit::class)->confirm($shop, (string) $ref);
        $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $shop)->first();
        return view('ra.direct-debit.show', [
            'mandate' => RaDirectDebit::mandate($shop), 'method' => RaDirectDebit::preference($shop),
            'hasCard' => str_starts_with((string) ($plan->payment_method_ref ?? ''), 'pm_'),
            'commission' => RaTradeCommission::enabled() ? RaTradeCommission::position($shop) : null,
            'collections' => DB::table('ra_dd_collections')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(24)->get(),
            'perks' => collect(['verified_badge' => 'Verified shop badge', 'nearby_repairs' => 'Top spot for nearby repairs', 'free_premium_theme' => 'Free premium website design'])
                ->map(fn ($label, $k) => ['label' => $label, 'on' => RaDirectDebit::perk($shop, $k)]),
        ]);
    }

    public function start(Request $r)
    {
        $shop = $this->owner($r);
        $shopRow = DB::table('ra_shops')->where('id', $shop)->first();
        $url = app(RaDirectDebit::class)->start($shop, (int) $r->user()->id, (string) $r->user()->email, (string) ($shopRow->name ?? 'Shop'),
            route('ra.direct-debit'), route('ra.direct-debit', ['cancelled' => 1]));
        return redirect()->away($url);
    }

    public function method(Request $r)
    {
        $shop = $this->owner($r);
        $d = $r->validate(['method' => 'required|in:direct_debit,card']);
        RaDirectDebit::setPreference($shop, $d['method'], (int) $r->user()->id);
        return redirect()->route('ra.direct-debit')->with('status', $d['method'] === 'card' ? 'Your bills will be paid by card.' : 'Your bills will be collected by Direct Debit.');
    }

    public function admin(Request $r)
    {
        abort_unless(RaDirectDebit::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        $names = DB::table('ra_shops')->pluck('name', 'id');
        return view('ra.direct-debit.admin', [
            'names' => $names, 'collecting' => app(RaDirectDebit::class)->collecting(),
            'mandates' => DB::table('ra_dd_mandates')->orderByDesc('needs_check')->orderByDesc('updated_at')->limit(200)->get(),
            'collections' => DB::table('ra_dd_collections')->orderByDesc('id')->limit(100)->get(),
            'commission' => RaTradeCommission::enabled() ? DB::table('ra_trade_order_commissions')->whereIn('status', ['accrued', 'collecting'])
                ->groupBy('trader_shop_id')->selectRaw('trader_shop_id, SUM(amount_pence) as owed, MIN(created_at) as oldest')->get() : collect(),
        ]);
    }
}
