<?php

namespace App\Http\Controllers;

use App\Services\RaPlatformBilling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Super Admin → Commissions & billing, and the shop owner's Billing page. */
class RaPlatformBillingController extends Controller
{
    public function __construct(private RaPlatformBilling $billing) {}

    private function admin(Request $r): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
        return (int) $u->id;
    }

    private function owner(Request $r): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->trashed() && $u->ra_shop_id, 403);
        return (int) $u->ra_shop_id;
    }

    public function index(Request $r)
    {
        $this->admin($r);
        $period = $r->query('period', now('Europe/London')->format('Y-m'));
        $period = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $period) ? $period : now('Europe/London')->format('Y-m');
        $shops = DB::table('ra_shops')->orderBy('name')->get(['id', 'name', 'status']);
        $rules = DB::table('ra_platform_fee_rules as r')->leftJoin('ra_shops as s', 's.id', '=', 'r.ra_shop_id')
            ->select('r.*', 's.name as shop_name')->orderBy('r.fee_type')->orderByRaw('r.ra_shop_id is not null')->orderByDesc('r.effective_from')->limit(300)->get();
        $charges = DB::table('ra_platform_charges as c')->join('ra_shops as s', 's.id', '=', 'c.ra_shop_id')->where('c.period', $period)
            ->select('c.*', 's.name as shop_name')->orderBy('s.name')->orderBy('c.id')->limit(500)->get();
        $statements = DB::table('ra_platform_statements as t')->join('ra_shops as s', 's.id', '=', 't.ra_shop_id')
            ->select('t.*', 's.name as shop_name')->orderByDesc('t.period')->orderBy('s.name')->limit(100)->get();
        $tradeRules = \Illuminate\Support\Facades\Schema::hasTable('ra_trade_fee_rules')
            ? DB::table('ra_trade_fee_rules')->whereNull('provider_application_id')->where('active', 1)->orderByDesc('effective_from')->first() : null;
        return view('ra.admin_platform_billing', ['stripe' => $this->billing->summary(), 'types' => RaPlatformBilling::TYPES, 'rules' => $rules,
            'shops' => $shops, 'charges' => $charges, 'statements' => $statements, 'period' => $period, 'tradeRule' => $tradeRules,
            'webhookUrl' => route('ra.store.webhook'), 'vat' => \App\Services\RaCompanyVat::available() ? \App\Services\RaCompanyVat::settings() : null]);
    }

    public function saveStripe(Request $r)
    {
        $actor = $this->admin($r);
        $d = $r->validate(['mode' => 'required|in:test,live', 'publishable_key' => 'nullable|string|max:255', 'secret_key' => 'nullable|string|max:255',
            'webhook_secret' => 'nullable|string|max:255', 'charging_enabled' => 'nullable|boolean']);
        $this->billing->saveStripe($actor, $d + ['charging_enabled' => $r->boolean('charging_enabled')]);
        return back()->with('message', 'Stripe settings saved.');
    }

    public function saveVat(Request $r)
    {
        $actor = $this->admin($r);
        $d = $r->validate(['vat_number' => 'nullable|string|max:30', 'effective_from' => 'nullable|date']);
        $s = app(\App\Services\RaCompanyVat::class)->save($actor, $r->boolean('vat_enabled'), $d['vat_number'] ?? null, $d['effective_from'] ?? null);
        return back()->with('message', $s->vat_enabled
            ? 'VAT saved. New statements issued from '.\Carbon\Carbon::parse($s->effective_from)->format('j M Y').' add 20% VAT. Statements already issued are not changed.'
            : 'VAT is off. New statements show net prices with no VAT. Statements already issued are not changed.');
    }

    public function check(Request $r)
    {
        $actor = $this->admin($r);
        return back()->with('message', $this->billing->checkConnection($actor));
    }

    public function saveRule(Request $r)
    {
        $actor = $this->admin($r);
        $d = $r->validate(['fee_type' => 'required|string|max:32', 'ra_shop_id' => 'nullable|integer|min:1', 'percentage' => 'nullable|string|max:12',
            'fixed' => 'nullable|string|max:14', 'effective_from' => 'required|date', 'reason' => 'required|string|max:500']);
        $this->billing->saveRule($actor, $d['fee_type'], isset($d['ra_shop_id']) ? (int) $d['ra_shop_id'] : null, (string) ($d['percentage'] ?? ''),
            (string) ($d['fixed'] ?? ''), $d['effective_from'], $d['reason']);
        return back()->with('message', 'Rate saved. Earlier charges are not recalculated.');
    }

    public function accrue(Request $r)
    {
        $actor = $this->admin($r);
        $d = $r->validate(['period' => 'required|string|size:7']);
        $n = $this->billing->accrue($d['period'], $actor);
        $s = $this->billing->buildStatements($d['period'], $actor);
        return redirect()->route('ra.admin.billing', ['period' => $d['period']])->with('message', "{$n} new charges worked out; {$s} statements updated.");
    }

    public function waive(Request $r, int $id)
    {
        $actor = $this->admin($r);
        $d = $r->validate(['reason' => 'required|string|max:500']);
        $this->billing->waive($actor, $id, $d['reason']);
        return back()->with('message', 'Charge waived.');
    }

    public function shopIndex(Request $r)
    {
        $shop = $this->owner($r);
        $statements = DB::table('ra_platform_statements')->where('ra_shop_id', $shop)->orderByDesc('period')->limit(36)->get();
        $charges = DB::table('ra_platform_charges')->where('ra_shop_id', $shop)->whereIn('ra_platform_statement_id', $statements->pluck('id'))
            ->where('status', '!=', 'waived')->orderBy('id')->get()->groupBy('ra_platform_statement_id');
        return view('ra.shop_billing', ['statements' => $statements, 'charges' => $charges, 'canPay' => $this->billing->chargingEnabled(), 'types' => RaPlatformBilling::TYPES]);
    }

    public function pay(Request $r, int $id)
    {
        $shop = $this->owner($r);
        $url = $this->billing->checkout($shop, (int) $r->user()->id, $id, route('ra.billing', ['paid' => 1]), route('ra.billing'));
        return redirect()->away($url);
    }
}
