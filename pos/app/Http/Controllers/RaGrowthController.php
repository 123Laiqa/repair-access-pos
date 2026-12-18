<?php

namespace App\Http\Controllers;

use App\Services\RaGrowthCentre;
use App\Services\RaPlatformStore;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Business Growth Centre (feature growth-centre). Shop owners choose a plan per service; Super Admin configures offers. */
class RaGrowthController extends Controller
{
    private function owner(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id && !$u->ra_support_grant_id, 403);
        abort_unless(RaShopFeatures::allows((int) $u->ra_shop_id, 'growth-centre'), 403, 'The Business Growth Centre is not switched on for your shop.');
        return $u;
    }

    public function index(Request $r, RaGrowthCentre $g)
    {
        $u = $this->owner($r);
        $services = $g->services()->map(function ($s) use ($g, $u) {
            $s->offers = collect(RaGrowthCentre::MODES)->keys()->filter(fn ($m) => in_array($m, $s->modes, true))->mapWithKeys(fn ($m) => [$m => $g->offer($s->key, $m, (int) $u->ra_shop_id)]);
            return $s;
        });
        $agreements = DB::table('ra_growth_agreements')->where('ra_shop_id', $u->ra_shop_id)->orderByDesc('id')->limit(20)->get();
        $tab = array_key_exists((string) $r->query('tab'), RaGrowthCentre::TABS) ? (string) $r->query('tab') : null;
        $tabCounts = collect(RaGrowthCentre::TABS)->map(fn ($t, $k) => $services->filter(fn ($s) => in_array($k, RaGrowthCentre::tabOf($s->key), true))->count());
        if ($tab) $services = $services->filter(fn ($s) => in_array($tab, RaGrowthCentre::tabOf($s->key), true))->values();
        return view('ra.growth.index', compact('services', 'agreements', 'tab', 'tabCounts'));
    }

    public function review(Request $r, RaGrowthCentre $g)
    {
        $u = $this->owner($r);
        $sel = (array) $r->input('selection', []);
        $quote = $g->quote((int) $u->ra_shop_id, $sel);
        return view('ra.growth.review', ['quote' => $quote, 'selection' => $sel, 'hash' => RaGrowthCentre::hash($quote), 'key' => RaGrowthCentre::newKey(),
            'cardReady' => app(RaPlatformStore::class)->ready()]);
    }

    public function accept(Request $r, RaGrowthCentre $g, RaPlatformStore $store)
    {
        $u = $this->owner($r);
        $d = $r->validate(['selection' => 'required|array', 'hash' => 'required|string|size:64', 'key' => 'required|string|max:80', 'agree' => 'accepted']);
        $a = $g->accept((int) $u->ra_shop_id, (int) $u->id, $d['selection'], $d['key'], $d['hash']);
        $g->syncToCrm($a, $u);
        if ($a->status === 'pending_payment' && !$a->stripe_subscription_id && \App\Services\RaKeepFree::on()) {
            \App\Services\RaKeepFree::audit((int) $u->ra_shop_id, (int) $u->id, 'growth.free_while_testing', ['agreement' => $a->id]);
            return redirect()->route('ra.growth')->with('message', 'Thanks — your choice is saved. Repair Access is free while we test, so nothing is charged. Soft Access will contact you before anything starts.');
        }
        if ($a->status === 'pending_payment' && !$a->stripe_subscription_id) {
            return redirect()->away($store->growthCheckout($a, route('ra.growth', ['paid' => $a->id]), route('ra.growth', ['cancelled' => $a->id])));
        }
        return redirect()->route('ra.growth')->with('message', match ($a->status) {
            'quote_requested' => 'Thanks — Soft Access will send you a quote for the services marked “quote”. Nothing is charged until you accept it.',
            'awaiting_billing' => 'Thanks — your choice is saved. Card billing is not switched on yet, so Soft Access will contact you before anything starts.',
            default => 'Saved.',
        });
    }

    // ---------- Super Admin ----------

    private function admin(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin', 403);
        return $u;
    }

    public function adminIndex(Request $r, RaGrowthCentre $g)
    {
        $this->admin($r);
        $offers = DB::table('ra_growth_offers')->orderByDesc('id')->limit(200)->get()->groupBy(fn ($o) => $o->service_key . '|' . $o->mode);
        return view('ra.growth.admin', ['services' => $g->services(false), 'offers' => $offers, 'shops' => DB::table('ra_shops')->orderBy('name')->get(['id', 'name']),
            'agreements' => DB::table('ra_growth_agreements as a')->join('ra_shops as s', 's.id', '=', 'a.ra_shop_id')->orderByDesc('a.id')->limit(50)->get(['a.*', 's.name as shop'])]);
    }

    public function adminService(Request $r, string $key)
    {
        $u = $this->admin($r);
        $d = $r->validate(['enabled' => 'nullable|boolean', 'modes' => 'nullable|array', 'modes.*' => 'in:ai,human,hybrid']);
        abort_unless(DB::table('ra_growth_services')->where('key', $key)->exists(), 404);
        DB::table('ra_growth_services')->where('key', $key)->update(['enabled' => (bool) ($d['enabled'] ?? false), 'modes_enabled' => json_encode(array_values($d['modes'] ?? [])), 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => null, 'action' => 'growth.service_changed', 'details' => json_encode(['service' => $key] + $d), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Service saved.');
    }

    public function adminOffer(Request $r, RaGrowthCentre $g)
    {
        $u = $this->admin($r);
        $d = $r->validate(['service_key' => 'required|string', 'mode' => 'required|in:ai,human,hybrid', 'ra_shop_id' => 'nullable|integer', 'price' => 'nullable|string|max:12',
            'tax_treatment' => 'required|in:standard_rated,zero_rated,exempt,outside_scope', 'frequency' => 'nullable|string|max:120', 'inclusions' => 'nullable|string|max:2000',
            'limits' => 'nullable|string|max:255', 'turnaround' => 'nullable|string|max:120', 'approvals' => 'nullable|string|max:255', 'published' => 'nullable|boolean', 'effective_from' => 'required|date']);
        $g->saveOffer($d, $u->id);
        return back()->with('message', 'New offer version saved.');
    }
}
