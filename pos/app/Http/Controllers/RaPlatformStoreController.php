<?php

namespace App\Http\Controllers;

use App\Services\RaPlatformStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RaPlatformStoreController extends RaOperationsController
{
    public function index(Request $request, RaPlatformStore $store)
    {
        $shop = $this->member($request, ['owner']);
        $mode = \Illuminate\Support\Facades\Schema::hasColumn('ra_shops', 'business_mode') ? (DB::table('ra_shops')->where('id', $shop)->value('business_mode') ?: 'retail') : 'retail';
        $audiences = $mode === 'both' ? ['retail', 'trade'] : [$mode];
        return view('ra.platform_store', ['products' => $store->products()->whereIn('audience', $audiences), 'subscriptions' => $store->subscriptions($shop), 'mode' => $mode]);
    }

    public function buy(Request $request, int $id, RaPlatformStore $store)
    {
        $shop = $this->member($request, ['owner']);
        $url = $store->checkout($shop, (int) $request->user()->id, $id, route('ra.store').'?paid=1', route('ra.store').'?cancelled=1');
        return redirect()->away($url);
    }

    private function admin(Request $request): void
    {
        $u = $request->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
    }

    public function adminIndex(Request $request, RaPlatformStore $store)
    {
        $this->admin($request);
        $subs = DB::table('ra_platform_subscriptions as s')->join('ra_shops as sh', 'sh.id', '=', 's.ra_shop_id')->join('ra_platform_products as p', 'p.id', '=', 's.ra_platform_product_id')
            ->orderByDesc('s.id')->limit(300)->get(['s.*', 'sh.name as shop_name', 'p.name as product_name']);
        return view('ra.admin_platform_store', ['products' => $store->products(false), 'subscriptions' => $subs,
            'stripeReady' => app(\App\Services\RaPlatformBilling::class)->secret() !== null && app(\App\Services\RaPlatformBilling::class)->webhookSecret() !== null]);
    }

    public function adminUpdate(Request $request, int $id, RaPlatformStore $store)
    {
        $this->admin($request);
        $data = $request->validate(['name' => 'required|string|max:120', 'description' => 'nullable|string|max:1000',
            'setup_fee' => 'required|numeric|min:0|max:1000000', 'annual_fee' => 'required|numeric|min:0|max:1000000', 'active' => 'nullable|boolean']);
        $store->updateProduct($id, (int) $request->user()->id, $data);
        return back()->with('message', 'Saved.');
    }

    public function webhook(Request $request, RaPlatformStore $store)
    {
        abort_if(strlen($request->getContent()) > 262144, 413);
        $store->webhook($request->getContent(), (string) $request->header('Stripe-Signature'));
        return response()->json(['received' => true]);
    }
}
