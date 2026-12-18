<?php

namespace App\Http\Controllers;

use App\Services\RaKeepFree;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** Super Admin > Keep it free: one switch that stops every Repair Access charge while the platform is being tested. */
class RaKeepFreeController extends Controller
{
    private function superAdmin(Request $r): object
    {
        abort_unless(Schema::hasTable('ra_platform_flags'), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return $u;
    }

    public function show(Request $r)
    {
        $this->superAdmin($r);
        return view('ra.admin.keep_free', ['on' => RaKeepFree::on(), 'given' => RaKeepFree::given()]);
    }

    public function save(Request $r)
    {
        $u = $this->superAdmin($r);
        $d = $r->validate(['keep_free' => 'required|in:0,1', 'confirm' => 'required_if:keep_free,0|nullable|in:START CHARGING'],
            ['confirm.*' => 'Type START CHARGING to switch Keep it free off.']);
        RaKeepFree::set($d['keep_free'] === '1', (int) $u->id);
        return redirect()->route('ra.admin.keep-free')->with('message', $d['keep_free'] === '1'
            ? 'Keep it free is on. Nothing is charged for any subscription or paid service.'
            : 'Keep it free is off. Normal prices now apply to subscriptions and paid services.');
    }
}
