<?php

namespace App\Http\Controllers;

use App\Services\Connections\RaGoogleCalendar as Cal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Batch 10: connect a branch's Google Calendar and copy booked appointments into it. Owner only. */
class RaGoogleCalendarController extends Controller
{
    private function owner(Request $r): object
    {
        abort_unless(Cal::available(), 403);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && $u->ra_role === 'owner', 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    private function branch(object $u, int $id): int
    {
        abort_unless(DB::table('ra_branches')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->exists(), 404);
        return $id;
    }

    public function index(Request $r)
    {
        $u = $this->owner($r);
        return view('ra.google_calendar.index', [
            'configured' => Cal::configured(),
            'branches' => DB::table('ra_branches as b')->leftJoin('ra_google_calendar_links as l', 'l.ra_branch_id', '=', 'b.id')
                ->where('b.ra_shop_id', $u->ra_shop_id)->where('b.is_active', 1)->orderBy('b.name')
                ->get(['b.id', 'b.name', 'l.id as link_id', 'l.calendar_id', 'l.active', 'l.last_run_at', 'l.last_error']),
        ]);
    }

    public function start(Request $r, int $branch)
    {
        $u = $this->owner($r);
        abort_unless(Cal::configured(), 409, 'Google Calendar isn\'t set up on this server yet.');
        $this->branch($u, $branch);
        $state = Str::random(40);
        $r->session()->put('ra_gcal_state', ['state' => $state, 'branch' => $branch, 'user' => (int) $u->id, 'at' => time()]);
        return redirect()->away(Cal::authUrl($state));
    }

    public function callback(Request $r)
    {
        $u = $this->owner($r);
        $saved = $r->session()->pull('ra_gcal_state');
        $ok = is_array($saved) && is_string($r->query('state')) && hash_equals($saved['state'], $r->query('state'))
            && (int) $saved['user'] === (int) $u->id && time() - (int) $saved['at'] < 900;
        if (!$ok) return redirect()->route('ra.google-calendar')->withErrors(['google' => 'That Google sign-in had expired or didn\'t match. Please press Connect again.']);
        if ($r->query('error') || !is_string($r->query('code'))) return redirect()->route('ra.google-calendar')->withErrors(['google' => 'Google access wasn\'t given, so nothing was connected.']);
        $branch = $this->branch($u, (int) $saved['branch']);
        $err = Cal::connect((int) $u->ra_shop_id, $branch, $r->query('code'), (int) $u->id);
        return $err ? redirect()->route('ra.google-calendar')->withErrors(['google' => $err])
            : redirect()->route('ra.google-calendar')->with('status', 'Connected. New bookings will appear in the calendar within a few minutes; use Sync now to copy them straight away.');
    }

    public function calendar(Request $r, int $branch)
    {
        $u = $this->owner($r);
        $d = $r->validate(['calendar_id' => 'required|string|max:255']);
        $err = Cal::setCalendar((int) $u->ra_shop_id, $this->branch($u, $branch), $d['calendar_id'], (int) $u->id);
        return $err ? back()->withErrors(['calendar_id' => $err]) : back()->with('status', 'Calendar saved.');
    }

    public function action(Request $r, int $branch, string $action)
    {
        $u = $this->owner($r);
        $shop = (int) $u->ra_shop_id;
        $this->branch($u, $branch);
        $link = DB::table('ra_google_calendar_links')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->first();
        abort_unless($link, 404);
        $msg = match ($action) {
            'sync' => (function () use ($shop) { $n = Cal::sync($shop); return "Added {$n['added']}, updated {$n['updated']}, removed {$n['removed']}, failed {$n['failed']}."; })(),
            'pause' => (function () use ($link) { DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['active' => false, 'updated_at' => now()]); return 'Paused. Events already in Google stay there.'; })(),
            'resume' => (function () use ($link) { DB::table('ra_google_calendar_links')->where('id', $link->id)->update(['active' => true, 'last_error' => null, 'updated_at' => now()]); return 'Syncing again.'; })(),
            'disconnect' => (function () use ($shop, $branch, $u) { Cal::disconnect($shop, $branch, (int) $u->id); return 'Disconnected, and Repair Access\'s access to the Google account was removed. Events already copied stay in Google.'; })(),
            default => abort(404),
        };
        return redirect()->route('ra.google-calendar')->with('status', $msg);
    }
}
