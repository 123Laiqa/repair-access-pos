<?php

namespace App\Http\Controllers;

use App\Support\RaSoundAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RaSoundAlertsController extends Controller
{
    private function user(Request $request)
    {
        $u = $request->user();
        abort_unless(RaSoundAlerts::available($u), 404);
        return $u;
    }

    /** New events since the browser's cursor, each with a stable id. Polled by open pages. */
    public function feed(Request $request)
    {
        $u = $this->user($request);
        $cursor = array_map('intval', array_filter((array) $request->query('after', []), fn ($v, $k) => isset(RaSoundAlerts::EVENTS[$k]) && ctype_digit((string) $v), ARRAY_FILTER_USE_BOTH));
        return response()->json(RaSoundAlerts::feed($u, $cursor))->header('Cache-Control', 'private, no-store');
    }

    /** Each person's own sound settings: mute, volume and per-event choices. */
    public function mine(Request $request)
    {
        $u = $this->user($request);
        $kinds = RaSoundAlerts::kinds($u);
        $defaults = RaSoundAlerts::defaults((int) $u->ra_shop_id);
        $branch = $u->ra_shop_id ? (int) \App\Support\RaActiveBranch::id($u) : 0;
        return view('ra.sounds.mine', ['prefs' => RaSoundAlerts::prefs($u), 'kinds' => $kinds,
            'shopSays' => collect($kinds)->mapWithKeys(fn ($k) => [$k => RaSoundAlerts::shopSays($defaults, $k, $branch)])->all(),
            'isOwner' => $u->ra_role === 'owner', 'audience' => ($u->ra_shop_id ?: 'platform') . '-' . $u->id]);
    }

    public function saveMine(Request $request)
    {
        $u = $this->user($request);
        $kinds = RaSoundAlerts::kinds($u);
        $data = $request->validate([
            'muted' => ['required', 'boolean'], 'volume' => ['required', Rule::in(RaSoundAlerts::VOLUMES)],
            'events' => ['sometimes', 'array'], 'events.*' => ['required', Rule::in(['default', 'on', 'off'])],
        ]);
        $events = [];
        foreach ($data['events'] ?? [] as $k => $v) {
            if (in_array($k, $kinds, true) && $v !== 'default') $events[$k] = $v === 'on';
        }
        DB::table('ra_user_sound_prefs')->updateOrInsert(['user_id' => $u->id], [
            'ra_shop_id' => $u->ra_shop_id, 'muted' => (bool) $data['muted'], 'volume' => $data['volume'],
            'events' => json_encode((object) $events), 'updated_at' => now(), 'created_at' => now(),
        ]);
        return redirect()->route('ra.sounds.mine')->with('message', 'Your sound settings are saved. They apply on every device you sign in on.');
    }

    private function owner(Request $request)
    {
        $u = $this->user($request);
        abort_unless($u->ra_role === 'owner' && $u->ra_shop_id, 403);
        return $u;
    }

    /** Owner: sound defaults for the whole shop and, where different, for each branch. */
    public function shop(Request $request)
    {
        $u = $this->owner($request);
        $branches = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->orderBy('name')->get(['id', 'name']);
        return view('ra.sounds.shop', ['defaults' => RaSoundAlerts::defaults((int) $u->ra_shop_id), 'branches' => $branches]);
    }

    public function saveShop(Request $request)
    {
        $u = $this->owner($request);
        $shop = (int) $u->ra_shop_id;
        $branchIds = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $events = array_keys(RaSoundAlerts::EVENTS);
        $data = $request->validate([
            'shop' => ['required', 'array'], 'shop.*' => ['required', 'boolean'],
            'branch' => ['sometimes', 'array'], 'branch.*' => ['array'], 'branch.*.*' => ['required', Rule::in(['shop', 'on', 'off'])],
        ]);
        foreach (array_keys($data['branch'] ?? []) as $b) abort_unless(in_array((int) $b, $branchIds, true), 403);
        DB::transaction(function () use ($data, $shop, $events, $u) {
            foreach ($events as $e) {
                if (!array_key_exists($e, $data['shop'])) continue;
                DB::table('ra_sound_defaults')->updateOrInsert(['ra_shop_id' => $shop, 'ra_branch_id' => 0, 'event' => $e],
                    ['enabled' => (bool) $data['shop'][$e], 'updated_by' => $u->id, 'updated_at' => now(), 'created_at' => now()]);
            }
            foreach ($data['branch'] ?? [] as $b => $row) {
                foreach ($row as $e => $v) {
                    if (!in_array($e, $events, true)) continue;
                    $key = ['ra_shop_id' => $shop, 'ra_branch_id' => (int) $b, 'event' => $e];
                    if ($v === 'shop') DB::table('ra_sound_defaults')->where($key)->delete();
                    else DB::table('ra_sound_defaults')->updateOrInsert($key, ['enabled' => $v === 'on', 'updated_by' => $u->id, 'updated_at' => now(), 'created_at' => now()]);
                }
            }
            DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $shop, 'action' => 'sound.defaults_changed',
                'details' => json_encode(['shop' => $data['shop'], 'branch' => $data['branch'] ?? []]), 'created_at' => now(), 'updated_at' => now()]);
        });
        return redirect()->route('ra.sounds.shop')->with('message', 'Shop sound defaults saved. People who chose their own setting keep it.');
    }
}
