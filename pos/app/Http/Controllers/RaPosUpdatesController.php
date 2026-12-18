<?php

namespace App\Http\Controllers;

use App\Services\RaPosUpdates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Owner "Update POS" page and Super Admin "POS versions" page (18 Dec brief). Off unless RA_POS_UPDATES is on. */
class RaPosUpdatesController extends Controller
{
    public function __construct(private RaPosUpdates $updates) {}

    private function owner(Request $r): int
    {
        abort_unless(RaPosUpdates::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id && !$u->ra_support_grant_id, 403);
        return (int) $u->ra_shop_id;
    }

    private function admin(Request $r): int
    {
        abort_unless(RaPosUpdates::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return (int) $u->id;
    }

    public function show(Request $r)
    {
        $shop = $this->owner($r);
        $latest = $this->updates->latest();
        $current = $this->updates->current($shop);
        return view('ra.pos_update', [
            'latest' => $latest, 'current' => $current, 'history' => $this->updates->history($shop),
            'ready' => $latest ? RaPosUpdates::isDeployed($latest) : false, 'busy' => $this->updates->busy($shop),
            'shared' => RaPosUpdates::shared(),
            'pending' => $latest ? DB::table('ra_shop_pos_updates')->where('ra_shop_id', $shop)->where('ra_pos_release_id', $latest->id)->first() : null,
        ]);
    }

    public function run(Request $r)
    {
        $shop = $this->owner($r);
        $d = $r->validate(['release' => 'required|integer']);
        $row = $this->updates->update($shop, (int) $r->user()->id, (int) $d['release']);
        return redirect()->route('ra.pos-update')->with($row->status === 'done' ? 'message' : 'notice', $row->message);
    }

    public function rollBack(Request $r)
    {
        $shop = $this->owner($r);
        $row = $this->updates->rollBack($shop, (int) $r->user()->id);
        return redirect()->route('ra.pos-update')->with('message', $row ? 'Moved back to the previous version.' : 'There is no update to roll back.');
    }

    public function admin_index(Request $r)
    {
        $this->admin($r);
        $releases = DB::table('ra_pos_releases')->orderByDesc('id')->get();
        $counts = DB::table('ra_shop_pos_updates')->selectRaw('ra_pos_release_id, status, COUNT(*) as n')->groupBy('ra_pos_release_id', 'status')->get()
            ->groupBy('ra_pos_release_id');
        return view('ra.admin_pos_releases', ['releases' => $releases, 'counts' => $counts, 'deployed' => RaPosUpdates::deployedRevision()]);
    }

    public function admin_store(Request $r)
    {
        $actor = $this->admin($r);
        $d = $r->validate([
            'version' => 'required|string|max:20|regex:/^[0-9A-Za-z.\-]+$/|unique:ra_pos_releases,version',
            'revision' => 'required|string|regex:/^[0-9a-f]{7,40}$/', 'summary' => 'required|string|max:255',
            'changes' => 'required|string|max:5000', 'downtime_minutes' => 'required|integer|min:0|max:240',
        ]);
        DB::table('ra_pos_releases')->insert($d + ['status' => 'draft', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.admin.pos-releases')->with('message', "Version {$d['version']} saved as a draft.");
    }

    public function admin_publish(Request $r, int $id)
    {
        $actor = $this->admin($r);
        $release = DB::table('ra_pos_releases')->where('id', $id)->first();
        abort_unless($release, 404);
        abort_unless($release->status === 'draft', 409, 'Only a draft can be published.');
        abort_unless(RaPosUpdates::isDeployed($release), 409, 'The server does not run this revision yet. Release it on the server first.');
        DB::table('ra_pos_releases')->where('id', $id)->where('status', 'draft')
            ->update(['status' => 'published', 'published_by' => $actor, 'published_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.admin.pos-releases')->with('message', "Version {$release->version} is published. Owners can now update.");
    }

    public function admin_withdraw(Request $r, int $id)
    {
        $this->admin($r);
        $n = DB::table('ra_pos_releases')->where('id', $id)->where('status', 'published')
            ->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'updated_at' => now()]);
        abort_unless($n === 1, 409, 'Only a published version can be withdrawn.');
        return redirect()->route('ra.admin.pos-releases')->with('message', 'Version withdrawn. Owners can no longer update to it.');
    }
}
