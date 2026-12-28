<?php

namespace App\Http\Controllers;

use App\Models\RaShop;
use App\Services\RaDesktopDevices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POS > Devices: approve, list and revoke desktop tills; review held offline work. */
class RaDesktopDevicesController extends Controller
{
    public function __construct(private RaDesktopDevices $devices) {}

    private function user(Request $r)
    {
        abort_unless($this->devices->enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    private function branchIds($u): array
    {
        $q = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', true);
        if ($u->ra_role !== 'owner') $q->whereIn('id', DB::table('ra_branch_user')->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->select('ra_branch_id'));
        return $q->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function index(Request $r)
    {
        $u = $this->user($r);
        $branchIds = $this->branchIds($u);
        $branches = DB::table('ra_branches')->whereIn('id', $branchIds)->orderBy('name')->get(['id', 'name']);
        $devices = DB::table('ra_devices as d')->leftJoin('ra_branches as b', 'b.id', '=', 'd.ra_branch_id')
            ->where('d.ra_shop_id', $u->ra_shop_id)->whereIn('d.ra_branch_id', $branchIds)
            ->orderByRaw("CASE d.status WHEN 'active' THEN 0 ELSE 1 END")->orderByDesc('d.id')->limit(100)
            ->get(['d.*', 'b.name as branch_name']);
        $review = DB::table('ra_device_outbox as o')->join('ra_devices as d', 'd.id', '=', 'o.ra_device_id')
            ->where('o.ra_shop_id', $u->ra_shop_id)->whereIn('o.ra_branch_id', $branchIds)->where('o.status', 'needs_review')
            ->orderBy('o.id')->limit(50)->get(['o.*', 'd.name as device_name']);
        $recent = DB::table('ra_device_outbox as o')->join('ra_devices as d', 'd.id', '=', 'o.ra_device_id')
            ->where('o.ra_shop_id', $u->ra_shop_id)->whereIn('o.ra_branch_id', $branchIds)->where('o.status', '!=', 'needs_review')
            ->orderByDesc('o.id')->limit(20)->get(['o.*', 'd.name as device_name']);
        $hours = $this->devices->offlineHours((int) $u->ra_shop_id);
        $pins = $this->devices->pinStatus((int) $u->ra_shop_id, $branchIds, $u->ra_role === 'owner');
        return view('ra.desktop-devices.index', compact('branches', 'devices', 'review', 'recent', 'hours', 'pins') + ['windows' => \App\Support\RaWindowsTill::build((int) $u->ra_shop_id), 'helper' => \App\Services\Computers\Computers::on((int) $u->ra_shop_id)]);
    }

    /** The Windows app, for the owner or a manager. */
    public function windows(Request $r)
    {
        $u = $this->user($r);
        if (!$b = \App\Support\RaWindowsTill::build((int) $u->ra_shop_id)) return redirect()->route('ra.devices.index')->withErrors(['app' => 'The Windows app is not available just now.']);
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => 'windows_app_downloaded', 'details' => json_encode(['version' => $b['version']]), 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->away(\App\Support\RaWindowsTill::link((int) $u->id, (int) $u->ra_shop_id));
    }

    /** The file itself. The signed link is the key: only windows() above gives one out. */
    public function windowsFile(Request $r)
    {
        abort_unless($b = \App\Support\RaWindowsTill::build((int) $r->query('s')), 404);
        return response()->download(\App\Support\RaWindowsTill::path($b), $b['file'], ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function approve(Request $r)
    {
        $u = $this->user($r);
        $d = $r->validate(['pairing_code' => 'required|string|max:12', 'branch_id' => 'required|integer|min:1']);
        $device = $this->devices->approve($u, $d['pairing_code'], (int) $d['branch_id']);
        return redirect()->route('ra.devices.index')->with('message', 'Till "'.$device->name.'" approved. It can now finish setting up.');
    }

    public function revoke(Request $r, int $id)
    {
        $u = $this->user($r);
        $d = $r->validate(['reason' => 'required|string|min:3|max:200']);
        $this->devices->revoke($u, $id, $d['reason']);
        return redirect()->route('ra.devices.index')->with('message', 'Till removed. It stops working the next time it connects.');
    }

    public function review(Request $r, int $id)
    {
        $u = $this->user($r);
        $d = $r->validate(['action' => 'required|in:post,resolve', 'note' => 'required|string|min:5|max:500']);
        $row = $this->devices->review($u, $id, $d['action'], $d['note']);
        return redirect()->route('ra.devices.index')->with('message', $d['action'] === 'post'
            ? 'Sale posted as receipt #RA-'.str_pad((string) $row->ra_sale_id, 6, '0', STR_PAD_LEFT).'. Stock stopped at zero; the shortfall is in the audit log.'
            : 'Marked as resolved without posting.');
    }

    public function settings(Request $r)
    {
        $u = $this->user($r);
        $d = $r->validate(['offline_hours' => 'required|integer']);
        $this->devices->setOfflineHours($u, (int) $d['offline_hours']);
        return redirect()->route('ra.devices.index')->with('message', 'Offline window saved. Tills pick it up the next time they connect.');
    }
}
