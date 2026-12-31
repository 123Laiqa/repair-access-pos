<?php

namespace App\Http\Controllers;

use App\Services\Computers\{Computers, ScreenHelp};
use App\Support\{RaW118ModuleAccess, RaWindowsTill};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** POS > This computer: Eva's limits, Stop, support and the record for one shop computer. And Super Admin's stop for every shop. */
class RaComputersController extends Controller
{
    /** @return array{0:object,1:object} the person and the computer, both from the same shop */
    private function who(Request $r, int $id, array $roles = ['owner', 'manager', 'cashier', 'technician', 'staff']): array
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active', 403);
        abort_unless(config('ra_desktop_devices.enabled') && Computers::on((int) $u->ra_shop_id), 404);
        abort_unless(in_array($u->ra_role, $roles, true), 403);
        $d = DB::table('ra_devices as d')->join('ra_branches as b', 'b.id', '=', 'd.ra_branch_id')->where('d.id', $id)->where('d.ra_shop_id', $u->ra_shop_id)->where('d.status', 'active')->first(['d.*', 'b.name as branch']);
        abort_unless($d, 404);
        if ($u->ra_role !== 'owner') abort_unless(DB::table('ra_branch_user')->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->where('ra_branch_id', $d->ra_branch_id)->exists(), 403);
        return [$u, $d];
    }

    private function back(int $id, string $said) { return redirect()->route('ra.computer', $id)->with('message', $said); }

    public function show(Request $r, int $id)
    {
        [$u, $d] = $this->who($r, $id);
        return view('ra.computers.show', ['d' => $d, 'rules' => Computers::rules($d), 'owner' => $u->ra_role === 'owner', 'reads' => in_array($u->ra_role, ['owner', 'manager'], true),
            'stopped' => (bool) Computers::master()->stopped, 'help' => $help = $this->helpNow($u, $d), 'visitor' => (bool) $u->ra_support_grant_id,
            'tickets' => $help['state'] === 'none' && RaW118ModuleAccess::allows($u, 'support') ? DB::table('ra_support_tickets')->where('ra_shop_id', $u->ra_shop_id)->whereNotIn('status', ['resolved', 'closed'])->orderByDesc('id')->limit(20)->pluck('subject', 'id') : collect(),
            'latest' => RaWindowsTill::build((int) $u->ra_shop_id)['version'] ?? null]);
    }

    public function save(Request $r, int $id)
    {
        [$u, $d] = $this->who($r, $id, ['owner']);
        $v = $r->validate(['from_hour' => 'required|integer|between:0,23', 'to_hour' => 'required|integer|between:1,24', 'job_minutes' => ['required', 'integer', Rule::in(Computers::JOB)], 'day_minutes' => ['required', 'integer', Rule::in(Computers::DAY)]]);
        Computers::save($u, $d, $v);
        return $this->back($id, 'Saved.');
    }

    public function addSite(Request $r, int $id)
    {
        [$u, $d] = $this->who($r, $id, ['owner']);
        return $this->back($id, Computers::addSite($u, $d, $r->validate(['site' => 'required|string|max:300'])['site']).' is on the list.');
    }

    public function dropSite(Request $r, int $id)
    {
        [$u, $d] = $this->who($r, $id, ['owner']);
        Computers::dropSite($u, $d, $r->validate(['site' => 'required|string|max:120'])['site']);
        return $this->back($id, 'Taken off the list.');
    }

    public function stop(Request $r, int $id)
    {
        [$u, $d] = $this->who($r, $id);
        Computers::stop($u, $d);
        return $this->back($id, 'Stopped. Nothing is running on this computer.');
    }

    // ---------- Screen help ----------

    /** What the support card shows. Never the key and never a picture. */
    private function helpNow(object $u, object $d): array
    {
        if (!ScreenHelp::on((int) $d->ra_shop_id)) return ['state' => 'none', 'cannot' => "Screen help isn't ready yet, so nobody can connect."];
        $h = ScreenHelp::open($d);
        return $h ? ['state' => $h->status, 'name' => $h->viewer_id ? ScreenHelp::name((int) $h->viewer_id) : null, 'left' => $h->status === 'live' ? ScreenHelp::left($h->ends_at) : null, 'paused' => (bool) $h->paused, 'cannot' => null]
            : ['state' => 'none', 'cannot' => ScreenHelp::cannotAsk($d)];
    }

    private function helper(Request $r, int $id, ?array $roles = null): array
    {
        $x = $roles ? $this->who($r, $id, $roles) : $this->who($r, $id);
        abort_unless(ScreenHelp::on((int) $x[0]->ra_shop_id), 404);
        return $x;
    }

    public function helpState(Request $r, int $id)
    {
        [$u, $d] = $this->helper($r, $id);
        return response()->json(array_diff_key($this->helpNow($u, $d), ['cannot' => 1]))->header('Cache-Control', 'no-store, private');
    }

    public function helpAsk(Request $r, int $id)
    {
        [$u, $d] = $this->helper($r, $id);
        ScreenHelp::ask($u, $d, 'page', $r->validate(['ticket' => 'nullable|integer'])['ticket'] ?? null);
        return $this->back($id, 'Asked. Stay at this computer: when somebody can help, a box opens in the app.');
    }

    public function helpSwitch(Request $r, int $id)
    {
        [$u, $d] = $this->helper($r, $id, ['owner']);
        abort_if($u->ra_support_grant_id, 403);
        $on = (bool) $r->validate(['on' => 'required|boolean'])['on'];
        Computers::helpSwitch($u, $d, $on);
        return $this->back($id, $on ? 'Screen help is on. Nobody can see this screen until you press Allow.' : 'Screen help is off.');
    }

    /** Asked by the app itself with the POS sign-in of whoever is at the computer. The proof is no use without the computer's own key. */
    public function helpWho(Request $r, int $id, string $uid)
    {
        [$u, $d] = $this->helper($r, $id);
        return response()->json(ScreenHelp::who($u, $d, $uid))->header('Cache-Control', 'no-store, private');
    }

    public function record(Request $r, int $id)
    {
        [, $d] = $this->who($r, $id, ['owner', 'manager']);
        $v = $r->validate(['day' => 'nullable|date_format:Y-m-d', 'part' => ['nullable', Rule::in(array_keys(Computers::PARTS))], 'save' => 'nullable|boolean']);
        $q = Computers::record($d, $v['day'] ?? null, $v['part'] ?? null);
        if (!empty($v['save'])) return response()->streamDownload(function () use ($q) {
            $f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF"); fputcsv($f, ['Date and time', 'Part', 'What happened', 'Website', 'Who']);
            // A cell that starts like a formula is written as text.
            $safe = fn ($t) => preg_match('/^[=+\-@\t\r]/', (string) $t) ? "'".$t : (string) $t;
            foreach ($q->limit(5000)->get() as $l) fputcsv($f, [\Illuminate\Support\Carbon::parse($l->happened_at)->tz('Europe/London')->format('d/m/Y H:i:s'), Computers::PARTS[$l->part] ?? $l->part, $safe($l->words), $safe($l->site), $safe($l->who)]);
        }, 'this-computer-'.$d->id.'-'.($v['day'] ?? 'record').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        return view('ra.computers.record', ['d' => $d, 'day' => $v['day'] ?? null, 'part' => $v['part'] ?? null, 'lines' => $q->paginate(100)->withQueryString()]);
    }

    private function admin(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        abort_unless(\Illuminate\Support\Facades\Schema::hasTable('ra_computer_rules'), 404);
        return $u;
    }

    public function all(Request $r)
    {
        $this->admin($r);
        return view('ra.computers.admin', ['master' => Computers::master(), 'computers' => DB::table('ra_devices as d')->join('ra_shops as s', 's.id', '=', 'd.ra_shop_id')->leftJoin('ra_computer_rules as c', 'c.ra_device_id', '=', 'd.id')
            ->where('d.status', 'active')->orderBy('s.name')->orderBy('d.name')->limit(500)->get(['d.id', 'd.name', 'd.platform', 'd.last_seen_at', 'd.ra_shop_id', 's.name as shop', 'c.app_version', 'c.eva_on', 'c.help_on'])]);
    }

    public function all_set(Request $r)
    {
        $u = $this->admin($r);
        $stop = $r->validate(['do' => 'required|in:stop,allow'])['do'] === 'stop';
        Computers::master_set($u, $stop);
        return redirect()->route('ra.admin.computers')->with('message', $stop ? 'Stopped on every shop\'s computer. Neither part can start until you allow it again.' : 'Allowed again. Each shop\'s own switches still decide.');
    }
}
