<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin > Mailbox settings (18 Dec 2026): the price per mailbox and the free trial period, saved for later.
 * Charging stays off (ra_business_email.charging_enabled), so shops create mailboxes without being charged.
 */
class RaMailboxPricingController extends Controller
{
    private function superAdmin(Request $r): object
    {
        abort_unless(Schema::hasTable('ra_mailbox_pricing'), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return $u;
    }

    public function show(Request $r)
    {
        $this->superAdmin($r);
        return view('ra.admin.mailbox_settings', ['row' => DB::table('ra_mailbox_pricing')->orderBy('id')->first(),
            'charging' => (bool) config('ra_business_email.charging_enabled')]);
    }

    public function save(Request $r)
    {
        $u = $this->superAdmin($r);
        $d = $r->validate(['price' => ['nullable', 'numeric', 'min:0', 'max:1000', 'regex:/^\d+(\.\d{1,2})?$/'], 'trial_days' => 'required|integer|min:0|max:365'],
            ['price.*' => 'Enter a price in pounds, for example 2 or 2.50, or leave it empty.']);
        $row = ['price_pence' => isset($d['price']) && $d['price'] !== '' ? (int) round(((float) $d['price']) * 100) : null,
            'trial_days' => (int) $d['trial_days'], 'updated_by' => $u->id, 'updated_at' => now()];
        $id = DB::table('ra_mailbox_pricing')->orderBy('id')->value('id');
        $id ? DB::table('ra_mailbox_pricing')->where('id', $id)->update($row) : DB::table('ra_mailbox_pricing')->insert($row + ['created_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => null, 'action' => 'email.mailbox_pricing_saved',
            'details' => json_encode(['price_pence' => $row['price_pence'], 'trial_days' => $row['trial_days']]), 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.admin.mailbox-settings')->with('message', 'Mailbox settings saved. Charging is still off, so shops are not charged.');
    }
}
