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
        return view('ra.features.shop', ['features' => RaShopFeatures::states($this->shop($request))]);
    }

    public function preference(Request $request, string $feature)
    {
        $shop = $this->shop($request);
        abort_unless(isset(RaShopFeatures::DEFINITIONS[$feature]), 404);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        DB::transaction(function () use ($shop, $feature, $data) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $enabled = (bool) $data['enabled'];
            abort_if($enabled && !RaShopFeatures::states($shop)[$feature]['entitled'], 403, 'This feature is outside your plan.');
            DB::table('ra_feature_preferences')->upsert(
                [['ra_shop_id' => $shop, 'feature' => $feature, 'enabled' => $enabled]],
                ['ra_shop_id', 'feature'], ['enabled']
            );
        }, 3);
        return redirect()->route('ra.features.shop')->with('message', 'Feature preference saved.');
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
