<?php

namespace App\Http\Controllers;

use App\Services\RaLiveSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Q-SUP-2 phase 1. Shop: POS → Live help. Super Admin: Live support → enter the shop's code → read-only view. */
class RaLiveSupportController extends Controller
{
    public function __construct(private RaLiveSupport $live) {}

    private function on(): void
    {
        abort_unless(RaLiveSupport::enabled(), 404);
    }

    // ---------- Shop ----------

    public function show(Request $r)
    {
        $this->on();
        $u = $r->user();
        abort_unless(RaLiveSupport::canShare($u), 403);
        $session = $this->live->current($u);
        $code = $session && $session->status === 'waiting' ? $r->session()->get('ra_live_support_code.' . $session->id) : null;
        $viewer = $session && $session->viewer_id ? DB::table('users')->where('id', $session->viewer_id)->value('name') : null;
        $history = DB::table('ra_live_support_sessions as s')->leftJoin('users as v', 'v.id', '=', 's.viewer_id')
            ->where('s.ra_shop_id', $u->ra_shop_id)->where('s.user_id', $u->id)->orderByDesc('s.id')->limit(10)
            ->get(['s.id', 's.status', 's.created_at', 's.joined_at', 's.ended_at', 's.end_reason', 'v.name as viewer']);
        return view('ra.live-support.shop', compact('session', 'code', 'viewer', 'history'));
    }

    public function start(Request $r)
    {
        $this->on();
        $r->validate(['consent' => 'accepted'], ['consent.accepted' => 'Tick the box to agree before sharing.']);
        [$session, $code] = $this->live->start($r->user());
        $r->session()->put('ra_live_support_code.' . $session->id, $code);
        return redirect()->route('ra.live_support')->with('message', 'Sharing is ready. Read the code to Soft Access support.');
    }

    public function stop(Request $r, int $id)
    {
        $this->on();
        $s = $this->live->ownSession($r->user(), $id);
        $this->live->end($s, 'shop', $r->user()->id, 'stopped_by_shop');
        $r->session()->forget('ra_live_support_code.' . $id);
        if ($r->expectsJson()) return response()->json(['state' => 'ended']);
        return back()->with('message', 'Sharing stopped. Soft Access support can no longer see your POS.');
    }

    public function frame(Request $r, int $id)
    {
        $this->on();
        $in = $r->validate([
            'path' => 'nullable|string|max:2000', 'title' => 'nullable|string|max:300',
            'html' => 'nullable|string', 'css' => 'nullable|string', 'same' => 'nullable|boolean', 'away' => 'nullable|boolean',
        ]);
        $out = $this->live->pushFrame($r->user(), $id, $in);
        $s = DB::table('ra_live_support_sessions')->find($id);
        $out['viewer'] = $s && $s->viewer_id && $out['state'] === 'live' ? DB::table('users')->where('id', $s->viewer_id)->value('name') : null;
        return response()->json($out)->header('Cache-Control', 'no-store');
    }

    // ---------- Super Admin ----------

    public function adminIndex(Request $r)
    {
        $this->on();
        abort_unless(RaLiveSupport::isStaff($r->user()), 403);
        $mine = DB::table('ra_live_support_sessions as s')->join('ra_shops as sh', 'sh.id', '=', 's.ra_shop_id')
            ->where('s.viewer_id', $r->user()->id)->where('s.status', 'live')->orderByDesc('s.id')
            ->get(['s.id', 's.joined_at', 's.expires_at', 'sh.name as shop_name']);
        $recent = DB::table('ra_live_support_sessions as s')->join('ra_shops as sh', 'sh.id', '=', 's.ra_shop_id')
            ->leftJoin('users as v', 'v.id', '=', 's.viewer_id')->whereNotNull('s.viewer_id')->orderByDesc('s.id')->limit(15)
            ->get(['s.id', 's.status', 's.joined_at', 's.ended_at', 's.end_reason', 'sh.name as shop_name', 'v.name as viewer']);
        return view('ra.live-support.admin-index', compact('mine', 'recent'));
    }

    public function join(Request $r)
    {
        $this->on();
        $d = $r->validate(['code' => 'required|string|max:20']);
        $s = $this->live->join($r->user(), $d['code']);
        return redirect()->route('ra.admin.live_support.view', $s->id);
    }

    public function view(Request $r, int $id)
    {
        $this->on();
        $s = $this->live->viewerSession($r->user(), $id);
        $shop = DB::table('ra_shops')->where('id', $s->ra_shop_id)->value('name');
        $sharer = DB::table('users')->where('id', $s->user_id)->value('name');
        $events = DB::table('ra_live_support_events')->where('session_id', $s->id)->orderBy('id')->get();
        return response()->view('ra.live-support.admin-view', compact('s', 'shop', 'sharer', 'events'))
            ->header('Cache-Control', 'no-store');
    }

    public function viewFrame(Request $r, int $id)
    {
        $this->on();
        return response()->json($this->live->frameFor($r->user(), $id))->header('Cache-Control', 'no-store');
    }

    public function adminEnd(Request $r, int $id)
    {
        $this->on();
        $s = $this->live->viewerSession($r->user(), $id);
        $this->live->end($s, 'staff', $r->user()->id, 'stopped_by_staff');
        return redirect()->route('ra.admin.live_support')->with('message', 'Session ended.');
    }
}
