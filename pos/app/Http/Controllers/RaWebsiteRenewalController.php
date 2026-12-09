<?php

namespace App\Http\Controllers;

use App\Services\RaWebsiteRenewal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Q-WEB-3. Super Admin → Website renewals: see each shop's website renewal state and record outcomes on staging. */
class RaWebsiteRenewalController extends Controller
{
    public function __construct(private RaWebsiteRenewal $renewals) {}

    private function staff(Request $r): void
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && RaWebsiteRenewal::installed(), 403);
    }

    public function index(Request $r)
    {
        $this->staff($r);
        $shops = DB::table('ra_shops')->orderBy('name')->get(['id', 'name']);
        foreach ($shops as $s) $s->sub = $this->renewals->row((int) $s->id);
        $events = DB::table('ra_website_subscription_events as e')->join('ra_shops as s', 's.id', '=', 'e.ra_shop_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.actor_id')->orderByDesc('e.id')->limit(25)
            ->get(['e.*', 's.name as shop_name', 'u.name as actor_name']);
        return view('ra.website-renewal.admin', ['shops' => $shops, 'events' => $events,
            'enforce' => (bool) config('ra_website_renewal.enforce'), 'grace' => RaWebsiteRenewal::graceDays()]);
    }

    public function record(Request $r, int $shop)
    {
        $this->staff($r);
        $d = $r->validate([
            'outcome' => 'required|in:failed,paid',
            'paid_until' => 'nullable|required_if:outcome,paid|date|after_or_equal:today',
            'note' => 'required|string|min:5|max:500',
        ]);
        $d['outcome'] === 'failed'
            ? $this->renewals->paymentFailed($shop, 'super_admin', (int) $r->user()->id, null, $d['note'])
            : $this->renewals->paymentRecorded($shop, 'super_admin', (int) $r->user()->id, null, $d['paid_until'], $d['note']);
        DB::table('ra_audit_logs')->insert(['actor_id' => $r->user()->id, 'ra_shop_id' => $shop, 'action' => 'website_renewal.' . $d['outcome'],
            'details' => json_encode(['note' => mb_substr($d['note'], 0, 500)]), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', $d['outcome'] === 'failed' ? 'Failed renewal recorded. The 14-day grace period has started.' : 'Payment recorded. The website is active.');
    }
}
