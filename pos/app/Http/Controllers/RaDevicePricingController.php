<?php

namespace App\Http\Controllers;

use App\Services\DevicePricing\RaDevicePricing;
use App\Services\DevicePricing\RaReferencePrices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POS > Product Catalogue > Device Buying & Selling (Dot's 17 Dec brief). Owners and managers.
 * Preview and apply also answer JSON, so the POS assistant uses the same checks, preview and log.
 */
class RaDevicePricingController extends Controller
{
    public function __construct(private RaDevicePricing $pricing, private RaReferencePrices $refs) {}

    /** Form percent (e.g. 5 or -2.5) → basis points; form pounds → pence. JSON callers send adjust_value as-is. */
    private function input(Request $r): array
    {
        $in = $r->all();
        if (!$r->isJson() && isset($in['adjust_amount'])) {
            $amount = (float) str_replace([',', '£', '%'], '', (string) $in['adjust_amount']);
            $in['adjust_value'] = ($in['adjust_type'] ?? 'percent') === 'percent' ? (int) round($amount * 100) : (int) round($amount * 100);
        }
        return $in;
    }

    public function index(Request $r)
    {
        $shop = $this->pricing->actor($r->user());
        $side = $r->input('side') === 'sell' ? 'sell' : 'buy';
        $devices = $this->pricing->devices($shop);
        $sources = DB::table('ra_reference_sources')->where('status', 'approved')->orderBy('name')->get()
            ->filter(fn ($s) => RaReferencePrices::canUse($s, 'show'))->values();
        $buy = DB::table('ra_sell_valuations as v')->join('ra_catalog_devices as d', 'd.id', '=', 'v.device_id')->where('v.ra_shop_id', $shop)
            ->where('v.active', 1)->whereNull('v.junked_at')->orderBy('d.brand')->orderBy('d.model')->orderBy('v.storage_gb')->limit(500)
            ->get(['v.id', 'v.device_id', 'v.storage_gb', 'v.grade', 'v.offer_pence', 'd.brand', 'd.model']);
        $sell = DB::table('ra_device_sell_prices as p')->join('ra_catalog_devices as d', 'd.id', '=', 'p.device_id')->where('p.ra_shop_id', $shop)
            ->orderBy('d.brand')->orderBy('d.model')->orderBy('p.storage_gb')->limit(500)
            ->get(['p.*', 'd.brand', 'd.model']);
        // References shown beside each price, per approved source the shop may see.
        $refFor = function (int $deviceId, ?int $storage, string $grade, string $side) use ($devices, $sources) {
            if (!isset($devices[$deviceId])) return [];
            $out = [];
            foreach ($sources as $s) {
                if (!in_array($s->price_type, config('ra_reference_prices.sides.'.$side), true)) continue;
                $ref = $this->refs->current((int) $s->id, $devices[$deviceId]['model_id'], $storage ?: null, $grade);
                if ($ref) $out[] = ['source' => $s->name, 'pence' => (int) $ref->price_pence, 'at' => $ref->observed_at, 'link' => $ref->link, 'stale' => RaReferencePrices::stale($ref)];
            }
            return $out;
        };
        $runs = DB::table('ra_device_price_runs as r')->leftJoin('users as u', 'u.id', '=', 'r.actor_id')->where('r.ra_shop_id', $shop)
            ->orderByDesc('r.id')->limit(20)->get(['r.*', 'u.name as by']);
        $rules = DB::table('ra_device_price_rules as r')->join('ra_reference_sources as s', 's.id', '=', 'r.source_id')->where('r.ra_shop_id', $shop)
            ->orderByDesc('r.id')->get(['r.*', 's.name as source']);
        $brands = \App\Support\RaBrandOrder::sort(collect($devices)->pluck('brand')->unique());
        return view('ra.catalog.device-pricing', compact('side', 'devices', 'sources', 'buy', 'sell', 'refFor', 'runs', 'rules', 'brands')
            + ['grades' => RaReferencePrices::grades(), 'unlinked' => DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', 1)->count() - count($devices),
               'preview' => session('device_preview'), 'previewInput' => session('device_preview_input')]);
    }

    public function preview(Request $r)
    {
        $shop = $this->pricing->actor($r->user());
        $in = $this->input($r);
        $p = $this->pricing->params($in);
        $pv = $this->pricing->preview($shop, $p);
        if ($r->expectsJson()) return response()->json($pv + ['params' => $p]);
        return redirect()->route('ra.device-pricing', ['side' => $p['side']])->with(['device_preview' => $pv, 'device_preview_input' => $p]);
    }

    public function apply(Request $r)
    {
        $shop = $this->pricing->actor($r->user());
        $r->validate(['fingerprint' => 'required|string|size:64', 'confirm' => 'accepted']);
        $in = $this->input($r);
        $p = $this->pricing->params($in);
        $mode = $r->isJson() && $r->input('mode') === 'assistant' ? 'assistant' : 'manual';
        $run = $this->pricing->apply($shop, $p, (string) $r->input('fingerprint'), $r->user()->id, $mode);
        $row = DB::table('ra_device_price_runs')->where('id', $run)->first();
        if ($r->expectsJson()) return response()->json(['run_id' => $run, 'applied' => $row->applied_count, 'skipped' => $row->skipped_count, 'failed' => $row->failed_count,
            'changes' => json_decode($row->changes, true), 'undo_path' => route('ra.device-pricing.undo', $run, false)]);
        return redirect()->route('ra.device-pricing', ['side' => $p['side']])->with('message', "Applied {$row->applied_count} prices; {$row->skipped_count} skipped, {$row->failed_count} changed by someone else meanwhile. You can undo this below.");
    }

    public function undo(Request $r, int $id)
    {
        $shop = $this->pricing->actor($r->user());
        [$restored, $kept] = $this->pricing->undo($shop, $id, $r->user()->id);
        if ($r->expectsJson()) return response()->json(['restored' => $restored, 'kept' => $kept]);
        return back()->with('message', "Undone: $restored prices restored".($kept ? ", $kept kept because they were changed again since." : '.'));
    }

    public function manual(Request $r)
    {
        $shop = $this->pricing->actor($r->user());
        $in = $r->all();
        if (!$r->isJson() && isset($in['price'])) $in['price_pence'] = (int) round((float) str_replace([',', '£'], '', (string) $in['price']) * 100);
        $run = $this->pricing->manual($shop, $in, $r->user()->id);
        if ($r->expectsJson()) return response()->json(['run_id' => $run], 201);
        return back()->with('message', 'Price saved. Nothing has been listed.');
    }

    public function suggest(Request $r)
    {
        $shop = $this->pricing->actor($r->user(), false);
        $d = $r->validate(['device_id' => 'required|integer', 'storage_gb' => 'nullable|integer|min:0|max:8192', 'colour' => 'nullable|string|max:80', 'grade' => 'required|string|max:40']);
        abort_unless(DB::table('ra_catalog_devices')->where('id', $d['device_id'])->where('ra_shop_id', $shop)->exists(), 404);
        return response()->json($this->pricing->suggest($shop, (int) $d['device_id'], isset($d['storage_gb']) ? (int) $d['storage_gb'] : null, $d['colour'] ?? null, $d['grade']));
    }

    public function rule(Request $r)
    {
        $shop = $this->pricing->actor($r->user());
        $in = $this->input($r);
        if (!$r->isJson() && isset($in['max_change_percent'])) $in['max_change_bps'] = (int) round((float) $in['max_change_percent'] * 100);
        $this->pricing->saveRule($shop, $in, $r->user()->id);
        return back()->with('message', !empty($in['recurring']) ? 'Rule saved. It runs once a day and pauses if references go stale.' : 'Rule saved. It runs only when you apply it.');
    }

    public function ruleToggle(Request $r, int $id)
    {
        $shop = $this->pricing->actor($r->user());
        $rule = DB::table('ra_device_price_rules')->where('id', $id)->where('ra_shop_id', $shop)->first();
        abort_unless($rule, 404);
        DB::table('ra_device_price_rules')->where('id', $id)->update(['active' => !$rule->active, 'paused_reason' => null, 'updated_at' => now()]);
        return back()->with('message', $rule->active ? 'Rule paused.' : 'Rule switched on.');
    }

    /** Runs one saved rule now, through the same preview → apply steps. */
    public function ruleRun(Request $r, int $id)
    {
        $shop = $this->pricing->actor($r->user());
        $rule = DB::table('ra_device_price_rules')->where('id', $id)->where('ra_shop_id', $shop)->first();
        abort_unless($rule, 404);
        $p = $this->pricing->params(RaDevicePricing::ruleParams($rule));
        $p['max_change_bps'] = null;
        $pv = $this->pricing->preview($shop, $p);
        return redirect()->route('ra.device-pricing', ['side' => $p['side']])->with(['device_preview' => $pv, 'device_preview_input' => $p]);
    }
}
