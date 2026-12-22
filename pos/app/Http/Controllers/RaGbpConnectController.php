<?php

namespace App\Http\Controllers;

use App\Services\RaGbpApi;
use App\Services\RaGbpSync;
use App\Services\RaGoogleConnect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * SEO part B: the owner connects the shop's Google account, links each branch to its Google location and presses
 * "Send to Google" for approved changes and posts. Everything here returns 404 while ra_gbp.api_enabled is off.
 * Managers and cashiers cannot use it.
 */
final class RaGbpConnectController extends Controller
{
    private const STATE_KEY = 'ra_gbp_oauth';
    private const STATE_TTL = 600;

    private function owner(Request $request): array
    {
        abort_unless(RaGbpApi::enabled() && Schema::hasTable('ra_gbp_connections'), 404);
        $u = RaSeoSettingsController::admin($request);
        abort_unless($u->ra_role === 'owner', 403, 'Only the shop owner can connect Google.');
        $shop = (int) $u->ra_shop_id;
        return [$u, $shop, RaGbpController::branchesFor($u, $shop)];
    }

    public function connect(Request $request)
    {
        [$u, $shop] = $this->owner($request);
        if (RaGoogleConnect::on()) return RaGoogleConnect::begin($request, 'business');
        $state = Str::random(40);
        $request->session()->put(self::STATE_KEY, ['state' => $state, 'shop' => $shop, 'user' => (int) $u->id, 'at' => time()]);
        $this->audit($u, 'gbp.connect_start', []);
        return redirect()->away(RaGbpApi::authUrl($state));
    }

    public function callback(Request $request)
    {
        [$u, $shop] = $this->owner($request);
        $saved = $request->session()->pull(self::STATE_KEY);
        $state = (string) $request->query('state', '');
        $valid = is_array($saved) && $state !== '' && hash_equals((string) $saved['state'], $state) && (int) $saved['shop'] === $shop
            && (int) $saved['user'] === (int) $u->id && time() - (int) $saved['at'] <= self::STATE_TTL;
        if (!$valid) return $this->back(null, 'The Google sign-in link expired or did not match. Start again.');
        if ($request->query('error') || !is_string($request->query('code')) || $request->query('code') === '') {
            return $this->back(null, 'Google connection cancelled.');
        }
        try {
            RaGbpApi::connect($shop, (int) $u->id, (string) $request->query('code'));
        } catch (\RuntimeException $e) {
            return $this->back(null, $e->getMessage());
        }
        $this->audit($u, 'gbp.connected', []);
        return $this->back(null, 'Connected to Google. Link each branch to its Google location.');
    }

    public function disconnect(Request $request)
    {
        [$u, $shop] = $this->owner($request);
        RaGbpApi::disconnect($shop);
        $this->audit($u, 'gbp.disconnected', []);
        return $this->back(null, 'Disconnected from Google. Approved changes are kept in the POS.');
    }

    /** Lists the Google locations the connected account can manage, to pick one for a branch. */
    public function locations(Request $request)
    {
        [$u, $shop, $branches] = $this->owner($request);
        $id = (int) $request->query('branch', $branches->keys()->first());
        abort_unless($branches->has($id), 403, 'Branch access denied.');
        abort_unless(RaGbpApi::connected($shop), 409, 'Connect Google first.');
        try {
            $locations = RaGbpApi::locations($shop);
        } catch (\RuntimeException $e) {
            return $this->back($id, $e->getMessage());
        }
        $linked = DB::table('ra_gbp_profiles')->where('ra_shop_id', $shop)->whereNotNull('google_location')->pluck('ra_branch_id', 'google_location');
        return view('ra.seo.google-locations', ['branch' => $branches[$id], 'locations' => $locations, 'linked' => $linked, 'branches' => $branches]);
    }

    public function link(Request $request)
    {
        [$u, $shop, $branches] = $this->owner($request);
        $d = $request->validate(['branch_id' => ['required', 'integer'], 'location' => ['nullable', 'string', 'regex:'.RaGbpApi::LOCATION_RE]]);
        $id = (int) $d['branch_id'];
        abort_unless($branches->has($id), 403, 'Branch access denied.');
        if (empty($d['location'])) {
            DB::table('ra_gbp_profiles')->where('ra_shop_id', $shop)->where('ra_branch_id', $id)->update(['google_location' => null, 'google_account' => null]);
            $this->audit($u, 'gbp.unlinked', ['branch' => $id]);
            return $this->back($id, 'Branch unlinked from Google.');
        }
        abort_unless(RaGbpApi::connected($shop), 409, 'Connect Google first.');
        // Re-read from Google so a crafted form cannot link a location the account does not manage.
        try {
            $loc = RaGbpApi::locations($shop)[$d['location']] ?? null;
        } catch (\RuntimeException $e) {
            return $this->back($id, $e->getMessage());
        }
        abort_unless($loc, 422, 'That location is not in your Google account.');
        $taken = DB::table('ra_gbp_profiles')->where('ra_shop_id', $shop)->where('google_location', $loc['name'])->where('ra_branch_id', '!=', $id)->exists();
        if ($taken) return $this->back($id, 'That Google location is already linked to another branch.');
        DB::table('ra_gbp_profiles')->updateOrInsert(['ra_branch_id' => $id], ['ra_shop_id' => $shop, 'google_location' => $loc['name'],
            'google_account' => $loc['account'], 'updated_by' => $u->id, 'updated_at' => now(), 'created_at' => now()]);
        $this->audit($u, 'gbp.linked', ['branch' => $id, 'location' => $loc['name']]);
        return $this->back($id, 'Branch linked to “'.$loc['title'].'”.');
    }

    public function send(Request $request)
    {
        [$u, $shop, $branches] = $this->owner($request);
        $id = (int) $request->validate(['branch_id' => ['required', 'integer']])['branch_id'];
        abort_unless($branches->has($id), 403, 'Branch access denied.');
        abort_unless(RaGbpApi::connected($shop), 409, 'Connect Google first.');
        try {
            $r = RaGbpSync::sendBranch($shop, $id);
        } catch (\RuntimeException $e) {
            return $this->back($id, $e->getMessage());
        }
        $this->audit($u, 'gbp.sent', ['branch' => $id] + array_diff_key($r, ['error' => 1]));
        $msg = "Sent to Google: {$r['sent']}. To copy by hand: {$r['manual']}. Failed: {$r['failed']}.".($r['expired'] ? " Expired posts skipped: {$r['expired']}." : '');
        return $this->back($id, $r['error'] ? $msg.' '.$r['error'] : $msg);
    }

    private function back(?int $branch, string $msg)
    {
        return redirect()->route('ra.seo.google', $branch ? ['branch' => $branch] : [])->with('message', $msg);
    }

    private function audit(object $u, string $action, array $details): void
    {
        if (!Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
