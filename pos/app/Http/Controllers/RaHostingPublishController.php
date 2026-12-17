<?php

namespace App\Http\Controllers;

use App\Services\RaExistingDomainSetup;
use App\Services\RaHostingAutoSetup;
use App\Services\RaHostingPublish;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Shop owner: the shop's pos. and testweb. addresses, and the separate "Go live to main domain" step. */
final class RaHostingPublishController extends Controller
{
    private function owner(Request $request): object
    {
        $u = $request->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->trashed() && !($u->ra_support_grant_id ?? null), 403);
        abort_unless(RaExistingDomainSetup::installed(), 404);
        return $u;
    }

    public function show(Request $request)
    {
        $u = $this->owner($request);
        $setup = DB::table('ra_hosting_setups')->where('ra_shop_id', $u->ra_shop_id)->whereNotNull('verification_status')->orderByDesc('id')->first();
        abort_unless($setup, 404);
        return view('ra.website.main_domain', ['setup' => $setup, 'publish' => RaHostingPublish::latest((int) $setup->id),
            'canPublish' => RaHostingPublish::enabled() && RaHostingPublish::setupFor((int) $u->ra_shop_id) !== null]);
    }

    public function publish(Request $request, RaHostingPublish $publish)
    {
        $u = $this->owner($request);
        abort_unless(RaHostingPublish::enabled(), 404);
        $request->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm you have checked your test website.']);
        $p = $publish->request((int) $u->ra_shop_id, (int) $u->id);
        return redirect()->route('ra.website.main_domain')->with('message', match ($p->status) {
            'published' => 'Your website is live on your main domain. A backup of the old site is kept.',
            'rolled_back' => 'Going live did not pass its checks, so your old website was put back. Nothing else changed.',
            default => 'Going live stopped: '.($p->last_message ?: $p->status),
        });
    }
}
