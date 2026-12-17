<?php

namespace App\Http\Controllers;

use App\Services\RaExistingDomainSetup;
use App\Services\RaHostingAutoSetup;
use App\Support\RaFrontendSites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Super admin: reseller domains that signups recognise, and the POS setups waiting on hosting steps. */
final class RaHostingSetupController extends Controller
{
    public function __construct(private RaHostingAutoSetup $setup) {}

    private function admin(Request $request): object
    {
        $u = $request->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
        abort_unless(RaHostingAutoSetup::installed(), 503, 'Signup auto-setup is not installed yet.');
        return $u;
    }

    public function index(Request $request)
    {
        $this->admin($request);
        $setups = DB::table('ra_hosting_setups as h')->join('ra_shops as s', 's.id', '=', 'h.ra_shop_id')
            ->orderByRaw("case h.status when 'failed' then 0 when 'needs_review' then 1 when 'waiting_for_operator' then 2 when 'queued' then 3 else 4 end")
            ->orderByDesc('h.id')->limit(200)->get(['h.*', 's.name as shop_name']);
        $domains = DB::table('ra_reseller_domains')->orderBy('domain')->get();
        return view('ra.admin_hosting_setup', ['setups' => $setups, 'labels' => RaExistingDomainSetup::STEP_LABELS, 'domains' => $domains,
            'enabled' => RaHostingAutoSetup::enabled(), 'driver' => $this->setup->driver()->name(), 'origin' => RaFrontendSites::ORIGIN_URL]);
    }

    public function addDomain(Request $request)
    {
        $u = $this->admin($request);
        $d = $request->validate(['domain' => 'required|string|max:190', 'note' => 'nullable|string|max:300']);
        $domain = RaHostingAutoSetup::normaliseDomain($d['domain']);
        if (!$domain) throw ValidationException::withMessages(['domain' => 'Enter a domain like yourshop.co.uk.']);
        if (RaHostingAutoSetup::ours($domain)) throw ValidationException::withMessages(['domain' => 'That is one of our own domains.']);
        DB::table('ra_reseller_domains')->insertOrIgnore(['domain' => $domain, 'source' => 'manual', 'note' => $d['note'] ?? null,
            'added_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        RaHostingAutoSetup::audit($u->id, null, 'hosting_setup.domain_added', ['domain' => $domain]);
        return back()->with('message', $domain.' added. New signups with this domain get their POS queued at '.RaHostingAutoSetup::posHost($domain).'.');
    }

    public function removeDomain(Request $request, int $id)
    {
        $u = $this->admin($request);
        $row = DB::table('ra_reseller_domains')->where('id', $id)->first();
        abort_unless($row, 404);
        DB::table('ra_reseller_domains')->where('id', $id)->delete();
        RaHostingAutoSetup::audit($u->id, null, 'hosting_setup.domain_removed', ['domain' => $row->domain]);
        return back()->with('message', $row->domain.' removed from the list. Existing setups are unchanged.');
    }

    public function sync(Request $request)
    {
        $this->admin($request);
        $n = $this->setup->syncDomains();
        return back()->with('message', $this->setup->driver()->domains() === null
            ? 'This hosting connection cannot list domains. Add them by hand below.' : $n.' new domain(s) found in the reseller account.');
    }

    public function update(Request $request, int $id)
    {
        $u = $this->admin($request);
        $d = $request->validate(['action' => 'required|in:retry,done,cancel,approve,reject']);
        $s = DB::table('ra_hosting_setups')->where('id', $id)->first();
        abort_unless($s, 404);
        abort_if(in_array($s->status, ['done', 'cancelled'], true), 409, 'This setup is already finished.');
        $checked = ($s->verification_status ?? null) !== null;
        // Existing-domain setups: the ownership decision is the operator's; the hosting steps are checked by the system, never marked done by hand.
        abort_if(!$checked && in_array($d['action'], ['approve', 'reject'], true), 422, 'This setup has no ownership check.');
        abort_if($checked && $d['action'] === 'done', 422, 'This setup finishes only when its checks pass. Use Try again.');
        if ($d['action'] === 'approve') {
            $s = app(RaExistingDomainSetup::class)->approve($id, $u->id);
            return back()->with('message', $s->domain.': ownership approved. '.($s->last_message ?: ''));
        }
        if ($d['action'] === 'reject') {
            app(RaExistingDomainSetup::class)->reject($id, $u->id);
            return back()->with('message', $s->domain.': ownership not accepted. Nothing was changed on the hosting.');
        }
        if ($d['action'] === 'retry') {
            $s = $this->setup->run($id);
            return back()->with('message', $s->pos_host.': '.($s->status === 'done' ? 'done.' : ($s->last_message ?: $s->status)));
        }
        if ($d['action'] === 'done') {
            $this->setup->finish($s, $u->id, 'Marked done by an operator');
            return back()->with('message', $s->pos_host.' is switched on.');
        }
        DB::table('ra_hosting_setups')->where('id', $id)->update(['status' => 'cancelled', 'completed_by' => $u->id, 'updated_at' => now()]);
        RaHostingAutoSetup::audit($u->id, (int) $s->ra_shop_id, 'hosting_setup.cancelled', ['setup' => $id]);
        return back()->with('message', $s->pos_host.' cancelled. Its POS address stays switched off.');
    }
}
