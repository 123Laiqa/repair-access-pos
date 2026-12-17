<?php

namespace App\Http\Controllers;

use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class RaManageFeaturesController extends Controller
{
    private function role(Request $request, string $role): object
    {
        $user = $request->user();
        abort_unless($user && !$user->trashed() && $user->ra_status === 'active' && $user->ra_role === $role, 403);
        return $user;
    }

    private function shop(Request $request): int
    {
        $shop = (int) $this->role($request, 'owner')->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    public function index(Request $request)
    {
        $shop = $this->shop($request);
        // Optional services shown in context (configured under Website settings → Services & charges).
        $methods = DB::getSchemaBuilder()->hasTable('ra_workflow_service_methods')
            ? DB::table('ra_workflow_service_methods')->where('ra_shop_id', $shop)->where('enabled', 1)->get(['workflow', 'method']) : collect();
        $services = [
            ['name' => 'Collection from the customer', 'on' => $methods->where('method', 'collection')->isNotEmpty(), 'where' => 'Website settings → Services & charges'],
            ['name' => 'On-site appointments (fix at my address)', 'on' => $methods->where('method', 'on_site')->isNotEmpty(), 'where' => 'Website settings → Services & charges'],
            ['name' => 'Postal service', 'on' => $methods->where('method', 'postal')->isNotEmpty(), 'where' => 'Website settings → Services & charges'],
            ['name' => 'Instant courier delivery', 'on' => false, 'where' => 'Not available yet — courier connections are a later release'],
        ];
        return view('ra.features.shop', ['features' => RaShopFeatures::states($shop), 'services' => $services,
            'tradePreset' => \App\Services\RaTradeLines::preset($shop), 'connections' => $this->connections($shop)]);
    }

    /**
     * For features that also need an outside account: whether that account is connected. Turning a feature on
     * and connecting its account are separate steps, so the catalogue shows both. Read-only.
     *
     * @return array<string, array{connected: bool, label: string}>
     */
    private function connections(int $shop): array
    {
        $has = fn (string $t) => DB::getSchemaBuilder()->hasTable($t);
        $out = [];
        if ($has('ra_royal_mail_connections')) {
            $on = DB::table('ra_royal_mail_connections')->where('ra_shop_id', $shop)->exists();
            $out['royal-mail'] = ['connected' => $on, 'label' => $on ? 'Royal Mail account connected' : 'Royal Mail account not connected'];
        }
        if ($has('ra_accounting_connections')) {
            $c = DB::table('ra_accounting_connections')->where('ra_shop_id', $shop)->where('status', 'connected')->first(['provider', 'organisation_name']);
            $out['accounting-sync'] = ['connected' => (bool) $c, 'label' => $c ? 'Connected to '.ucfirst((string) $c->provider).' ('.$c->organisation_name.')' : 'Accounting software not connected'];
        }
        if ($has('ra_api_clients')) {
            $n = DB::table('ra_api_clients')->where('ra_shop_id', $shop)->whereNull('revoked_at')->count();
            $out['catalogue-api'] = ['connected' => $n > 0, 'label' => $n ? $n.' active API key'.($n === 1 ? '' : 's') : 'No API key yet'];
        }

        return $out;
    }

    /** Trade POS: one-click setup of the Parts / Accessories / Device sales switches. */
    public function tradePreset(Request $request)
    {
        $shop = $this->shop($request);
        $data = $request->validate(['preset' => ['required', Rule::in(array_keys(\App\Services\RaTradeLines::PRESETS))]]);
        \App\Services\RaTradeLines::applyPreset($shop, $data['preset'], (int) $request->user()->id);
        return redirect()->route('ra.features.shop')->with('message', 'Set up for '.\App\Services\RaTradeLines::PRESETS[$data['preset']]['name'].'. You can still change each switch below. Stock, prices and past sales are unchanged.');
    }

    public function preference(Request $request, string $feature)
    {
        $shop = $this->shop($request);
        abort_unless(isset(RaShopFeatures::DEFINITIONS[$feature]), 404);
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'confirmed' => ['sometimes', 'boolean']]);
        // POS-02: switching VAT controls off shows its effect first; it never changes tax on sales.
        if ($feature === 'retail-vat' && !$data['enabled'] && !$request->boolean('confirmed')) {
            return view('ra.features.vat_confirm', ['tax' => DB::table('ra_tax_settings')->where('ra_shop_id', $shop)->first(),
                'branchTax' => DB::table('ra_branch_tax_settings')->where('ra_shop_id', $shop)->count()]);
        }
        // Switching a feature off pauses the sub-features that need it; their own choices are kept and come back
        // when it is switched on again (see RaShopFeatures::applyParents). Nothing else is changed here.
        $before = RaShopFeatures::states($shop);
        $effect = DB::transaction(function () use ($shop, $feature, $data, $before) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $enabled = (bool) $data['enabled'];
            abort_if($enabled && !RaShopFeatures::states($shop)[$feature]['entitled'], 403, 'This feature is outside your plan.');
            DB::table('ra_feature_preferences')->upsert(
                [['ra_shop_id' => $shop, 'feature' => $feature, 'enabled' => $enabled]],
                ['ra_shop_id', 'feature'], ['enabled']
            );
            $after = RaShopFeatures::states($shop);
            $paused = array_keys(array_filter($after, fn ($st, $k) => $k !== $feature && ($before[$k]['enabled'] ?? false) && !$st['enabled'], ARRAY_FILTER_USE_BOTH));
            $resumed = array_keys(array_filter($after, fn ($st, $k) => $k !== $feature && !($before[$k]['enabled'] ?? false) && $st['enabled'], ARRAY_FILTER_USE_BOTH));
            DB::table('ra_audit_logs')->insert(['actor_id' => request()->user()->id, 'ra_shop_id' => $shop, 'action' => 'feature.preference_changed',
                'details' => json_encode(['feature' => $feature, 'enabled' => (bool) $data['enabled'], 'paused' => $paused, 'resumed' => $resumed]), 'created_at' => now(), 'updated_at' => now()]);
            return ['paused' => $paused, 'resumed' => $resumed];
        }, 3);
        $names = fn ($keys) => implode(', ', array_map(fn ($k) => RaShopFeatures::DEFINITIONS[$k]['name'], $keys));
        $msg = 'Feature preference saved.' . ($effect['paused'] ? ' Paused until it is back on: ' . $names($effect['paused']) . '. Their own settings are kept.' : '')
            . ($effect['resumed'] ? ' Back on as you left them: ' . $names($effect['resumed']) . '.' : '');
        if ($request->input('return') === 'delivery-methods' && \App\Support\RaDeliveryMethods::enabled()) {
            return redirect()->route('ra.hub.delivery')->with('message', $msg)->with('features_link', true);
        }
        return redirect()->route('ra.features.shop')->with('message', $msg);
    }

    public function admin(Request $request)
    {
        $this->role($request, 'super_admin');
        $plans = DB::table('ra_feature_plans')->orderBy('name')->get();
        $entitlements = DB::table('ra_feature_entitlements')->get()->groupBy('plan_id');
        $shops = DB::table('ra_shops as s')->leftJoin('ra_feature_shop_plans as a', 'a.ra_shop_id', '=', 's.id')
            ->select('s.id', 's.name', 'a.plan_id')->orderBy('s.name')->orderBy('s.id')->paginate(25);
        return view('ra.features.admin', ['features' => RaShopFeatures::DEFINITIONS, 'plans' => $plans,
            'entitlements' => $entitlements, 'shops' => $shops]);
    }

    public function plan(Request $request, ?int $plan = null)
    {
        $this->role($request, 'super_admin');
        if ($plan !== null) abort_unless(DB::table('ra_feature_plans')->where('id', $plan)->exists(), 404);
        $data = $request->validate([
            'name' => ['required','string','max:100',Rule::unique('ra_feature_plans', 'name')->ignore($plan)],
            'features' => ['sometimes','array'],
            'features.*' => ['string','distinct',Rule::in(array_keys(RaShopFeatures::DEFINITIONS))],
        ]);
        DB::transaction(function () use ($plan, $data) {
            if ($plan === null) {
                $plan = DB::table('ra_feature_plans')->insertGetId(['name' => $data['name']]);
            } else {
                DB::table('ra_feature_plans')->where('id', $plan)->lockForUpdate()->first();
                DB::table('ra_feature_plans')->where('id', $plan)->update(['name' => $data['name']]);
            }
            $selected = $data['features'] ?? [];
            $items = DB::table('ra_feature_entitlements')->where('plan_id', $plan);
            (clone $items)->whereNotIn('feature', $selected)->delete();
            foreach ($selected as $feature) {
                DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => $plan, 'feature' => $feature]);
            }
        }, 3);
        return redirect()->route('ra.features.admin')->with('message', 'Plan and included features saved.');
    }

    public function assign(Request $request, int $shop)
    {
        $this->role($request, 'super_admin');
        $data = $request->validate(['plan_id' => ['required','integer',Rule::exists('ra_feature_plans', 'id')]]);
        DB::transaction(function () use ($shop, $data) {
            abort_unless(DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(), 404);
            DB::table('ra_feature_shop_plans')->upsert([['ra_shop_id' => $shop, 'plan_id' => $data['plan_id']]], ['ra_shop_id'], ['plan_id']);
        }, 3);
        return redirect()->route('ra.features.admin')->with('message', 'Shop plan updated. Its feature preferences have been kept.');
    }
}
