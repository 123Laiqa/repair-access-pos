<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Computers\{Computers, Pictures, ScreenHelp};
use App\Services\RaSignInMemory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Screen help in Super Admin: open requests, and the live picture for the one person helping. Named staff with two-step sign-in only. */
class RaComputerHelpController extends Controller
{
    private function helper(Request $r): User
    {
        abort_unless(ScreenHelp::anywhere(), 404);
        $u = $r->user();
        abort_unless(ScreenHelp::helper($u), 403);
        // Asked for here and not left to RA_MFA_ENFORCE: a code in this sign-in, even where two-step is switched off for everybody or this device is trusted.
        $s = $r->session();
        if ($u->hasMfa() && $s->get('ra_mfa_passed') === $u->id && $s->get(RaSignInMemory::SESSION_TRUSTED) !== $u->id) return $u;
        if ($r->expectsJson() || !$r->isMethod('GET') || $r->routeIs('ra.admin.computer_help.picture')) abort(403, 'Enter your authenticator code first.');
        $s->forget(['ra_mfa_passed', RaSignInMemory::SESSION_TRUSTED]);
        $s->put('url.intended', $r->fullUrl());
        abort(redirect()->route($u->hasMfa() ? 'ra.mfa.challenge' : 'ra.mfa.setup')->withErrors(['code' => 'Screen help needs two-step sign-in.']));
    }

    private function key(Request $r, string $uid): ?string { return $r->session()->get('ra_help.'.$uid); }

    private function rows()
    {
        return DB::table('ra_computer_helps as h')->join('ra_shops as s', 's.id', '=', 'h.ra_shop_id')->join('ra_devices as d', 'd.id', '=', 'h.ra_device_id')->leftJoin('ra_branches as b', 'b.id', '=', 'h.ra_branch_id')
            ->leftJoin('users as a', 'a.id', '=', 'h.asked_by')->leftJoin('users as y', 'y.id', '=', 'h.allowed_by')->leftJoin('users as v', 'v.id', '=', 'h.viewer_id')->leftJoin('ra_support_tickets as t', 't.id', '=', 'h.ra_support_ticket_id')
            ->select('h.*', 's.name as shop', 'd.name as till', 'b.name as branch', 'a.name as asker', 'y.name as allower', 'v.name as viewer', 't.subject as ticket');
    }

    public function index(Request $r)
    {
        $this->helper($r);
        ScreenHelp::tidy();
        return response()->view('ra.computers.help-index', ['open' => $this->rows()->whereNotNull('h.open_device_id')->orderBy('h.id')->get(), 'past' => $this->rows()->where('h.status', 'ended')->orderByDesc('h.id')->limit(20)->get(),
            'mine' => fn (string $uid) => $this->key($r, $uid) !== null, 'ready' => Pictures::folder() !== null, 'enforced' => (bool) config('ra_identity.mfa_enforce')])->header('Cache-Control', 'no-store, private');
    }

    public function offer(Request $r, string $uid)
    {
        $key = ScreenHelp::offer($this->helper($r), $uid);
        if (!$key) return redirect()->route('ra.admin.computer_help')->withErrors(['help' => 'Somebody else took that request, or it has lapsed.']);
        $r->session()->put('ra_help.'.$uid, $key);
        return redirect()->route('ra.admin.computer_help.show', $uid);
    }

    public function show(Request $r, string $uid)
    {
        $u = $this->helper($r); $h = ScreenHelp::find($uid);
        if ($h->status === 'ended') return redirect()->route('ra.admin.computer_help')->with('message', 'That session is over: '.lcfirst(ScreenHelp::WHY[$h->end_why] ?? 'it ended').'.');
        abort_unless(ScreenHelp::views($u, $h, $this->key($r, $uid)), 403, 'One person helps at a time, in the browser they started from.');
        return response()->view('ra.computers.help-view', ['h' => $this->rows()->where('h.id', $h->id)->first()])->header('Cache-Control', 'no-store, private');
    }

    /** Four bytes for the length of the state, the state, then the encrypted picture. The viewer's own browser opens it. */
    public function picture(Request $r, string $uid)
    {
        $u = $this->helper($r); $h = ScreenHelp::find($uid);
        // Over: its own viewer is told so, and nobody gets a picture.
        $mine = $h->status === 'ended' ? (int) $h->viewer_id === (int) $u->id : ScreenHelp::views($u, $h, $this->key($r, $uid));
        abort_unless($mine, 403);
        [$say, $picture] = ScreenHelp::look($h, max(0, (int) $r->query('have')));
        if ($say['state'] === 'live') $say['by'] = ScreenHelp::name((int) DB::table('ra_computer_helps')->where('id', $h->id)->value('allowed_by'));
        $say = json_encode($say);
        return response(pack('N', strlen($say)).$say.$picture, 200, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function end(Request $r, string $uid)
    {
        $u = $this->helper($r); $h = ScreenHelp::find($uid);
        abort_unless($h->status === 'ended' || (int) $h->viewer_id === (int) $u->id, 403);
        if ($h->status !== 'ended') ScreenHelp::end($h, 'stopped_staff', $u);
        $r->session()->forget('ra_help.'.$uid);
        return redirect()->route('ra.admin.computer_help')->with('message', 'The session has ended.');
    }

    // ---------- Eva, in the shop's POS ----------

    /** She may open a request or stop a session. There is no way to allow one here, and nothing here ever holds a picture. */
    public function eva(Request $r)
    {
        $u = $r->user();
        abort_unless($u && ScreenHelp::forEva($u), 404);
        $v = $r->validate(['do' => ['required', Rule::in(['ask', 'stop'])], 'computer' => 'nullable|integer']);
        $d = ScreenHelp::computer($u, $v['computer'] ?? null);
        if (!$d) return response()->json(['message' => 'I can\'t tell which computer. Open the Repair Access Till app on the one that needs help, and ask there.'], 422);
        if ($v['do'] === 'stop') { Computers::stop($u, $d, 'stopped_eva'); return response()->json(['message' => 'Stopped. Nobody can see this screen.']); }
        ScreenHelp::ask($u, $d, 'eva');
        return response()->json(['message' => 'Repair Access has been asked. When somebody offers to help, a box opens in the app on '.$d->name.'. Only the owner or a manager can press Allow there.']);
    }
}
