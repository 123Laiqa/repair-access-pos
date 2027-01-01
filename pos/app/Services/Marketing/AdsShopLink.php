<?php
namespace App\Services\Marketing;

use App\Services\RaMarketing;
use App\Support\RaActiveBranch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Schema};

final class AdsShopLink
{
    public const SESSION = 'ra_ads_pending_selection';

    public static function on(?int $shop = null): bool
    {
        if (!config('ra_marketing.google_ads.verified_shop_links')) return false;
        $shops = trim((string) config('ra_marketing.google_ads.verified_shop_links_shops', '0'));
        if ($shops === '0' || $shops === '') return false;
        if ($shop !== null && ($shop < 1 || ($shops !== 'all' && !in_array((string) $shop, explode(',', $shops), true)))) return false;
        abort_unless(Schema::hasColumn('ra_marketing_connections', 'ads_auth_context')
            && Schema::hasTable('ra_ads_agency_requests'), 503, 'Google Ads verification is awaiting setup.');
        return true;
    }

    public static function canView(User $u): bool
    {
        if (!self::on((int) $u->ra_shop_id) && (!Schema::hasTable('ra_marketing_connections') || (self::active((int) $u->ra_shop_id)->ads_auth_context ?? null) !== 'direct')) return true;
        if ($u->ra_support_grant_id) return false;
        if ($u->ra_role === 'owner') return true;
        if ($u->ra_role !== 'manager') return false;
        $all = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->whereNull('deleted_at')->count();
        return $all > 0 && RaActiveBranch::allowed($u)->count() === $all;
    }

    /** Report/contact visibility: only current advertiser and only personnel entitled to all branches.
     * Unclassified legacy call ids are intentionally hidden while staged, not guessed or rewritten. */
    public static function scopeContacts($query, int $shop, array $branches)
    {
        $c = self::active($shop);
        if (!self::on($shop) && ($c->ads_auth_context ?? null) !== 'direct') return $query;
        $all = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $whole = $all && !array_diff($all, $branches);
        return $query->where(function ($q) use ($whole, $c) {
            $q->where('channel', '!=', 'google_ads');
            if ($whole && $c && preg_match('/^\d{10}$/D', (string) $c->account_id)) {
                $q->orWhere(fn ($ads) => $ads->where('channel', 'google_ads')->where('external_id', 'like', 'customers/'.$c->account_id.'/callViews/%'));
            }
        });
    }

    public static function client(): GoogleAdsApiClient
    {
        return new GoogleAdsApiClient((array) config('ra_marketing.google_ads') + ['direct_oauth' => true]);
    }

    public static function beginSelection(Request $r, string $code, string $redirect): void
    {
        $a = self::client()->exchange($code, $redirect);
        abort_unless(!empty($a['refresh']), 409, 'Connect again to allow daily reporting.');
        $r->session()->put(self::SESSION, [
            'shop' => (int) $r->user()->ra_shop_id, 'user' => (int) $r->user()->id,
            'expires' => now()->addSeconds(min(600, max(1, $a['expires_in'] - 60)))->timestamp, 'accounts' => $a['accounts'],
            'credentials' => Crypt::encryptString(json_encode($a, JSON_THROW_ON_ERROR)),
        ]);
    }

    public static function pending(Request $r): ?array
    {
        $p = $r->session()->get(self::SESSION);
        return is_array($p) && $p['shop'] === (int) $r->user()->ra_shop_id && $p['user'] === (int) $r->user()->id
            && $p['expires'] >= now()->timestamp ? $p : null;
    }

    public static function select(Request $r, string $cid, bool $ask): void
    {
        $p = self::pending($r);
        abort_unless($p, 409, 'Start a new Google sign-in to choose an advertiser.');
        abort_unless(in_array($cid, $p['accounts'], true), 422, 'Choose one of your listed advertiser accounts.');
        $a = json_decode(Crypt::decryptString($p['credentials']), true, flags: JSON_THROW_ON_ERROR);
        $connection = (object) ['account_id' => $cid, 'ads_auth_context' => 'direct',
            'token_encrypted' => Crypt::encryptString($a['access']), 'token_expires_at' => now()->addMinutes(2), 'refresh_encrypted' => null];
        abort_unless(self::client()->verifyDirectAdvertiser($connection), 422, 'Choose a directly accessible advertiser, not a manager account.');
        $shop = (int) $r->user()->ra_shop_id; $actor = (int) $r->user()->id;
        DB::transaction(function () use ($a, $shop, $actor, $cid, $ask) {
            DB::table('ra_shops')->orderBy('id')->lockForUpdate()->get(['id']);
            abort_if(DB::table('ra_marketing_connections')->where('platform', 'google_ads')->where('status', 'active')
                ->where('account_id', $cid)->where('ra_shop_id', '!=', $shop)->exists(), 409, 'This advertiser is already linked to another shop. Ask the team to review.');
            self::withdraw($shop, $actor);
            $a['account_id'] = $cid; $a['account_name'] = RaMarketing::adsAccountName($cid);
            RaMarketing::storeConnections($shop, $actor, 'google_ads', ['google_ads' => $a]);
            DB::table('ra_marketing_connections')->where('ra_shop_id', $shop)->where('platform', 'google_ads')->update(['ads_auth_context' => 'direct']);
            if ($ask) self::request($shop, $actor, $cid);
        });
        $r->session()->forget(self::SESSION);
        RaMarketing::syncAds($shop);
    }

    public static function active(int $shop): ?object
    {
        return DB::table('ra_marketing_connections')->where('ra_shop_id', $shop)->where('platform', 'google_ads')->where('status', 'active')->first();
    }

    public static function request(int $shop, int $actor, string $cid): void
    {
        $c = self::active($shop);
        abort_unless($c && $c->ads_auth_context === 'direct' && $c->account_id === $cid, 409, 'First verify this shop’s advertiser.');
        if (DB::table('ra_ads_agency_requests')->where('ra_shop_id', $shop)->where('customer_id', $cid)->where('status', 'pending')->exists()) return;
        DB::table('ra_ads_agency_requests')->insert(['ra_shop_id' => $shop, 'customer_id' => $cid, 'requested_by' => $actor,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        RaMarketing::audit($shop, $actor, 'marketing.ads_agency_requested', ['customer_id' => $cid]);
    }

    public static function withdraw(int $shop, int $actor): void
    {
        if (!Schema::hasTable('ra_ads_agency_requests')) return;
        if (DB::table('ra_ads_agency_requests')->where('ra_shop_id', $shop)->where('status', 'pending')
            ->update(['status' => 'withdrawn', 'decided_by' => $actor, 'decided_at' => now(), 'updated_at' => now()]))
            RaMarketing::audit($shop, $actor, 'marketing.ads_agency_withdrawn', []);
    }

    // A human review receipt is not a Google grant, credential or account link.
    public static function review(int $id, int $actor): void
    {
        DB::transaction(function () use ($id, $actor) {
            $row = DB::table('ra_ads_agency_requests')->where('id', $id)->where('status', 'pending')->lockForUpdate()->first();
            abort_unless($row, 409);
            abort_unless(self::on((int) $row->ra_shop_id), 404);
            $c = self::active($row->ra_shop_id);
            abort_unless($c && $c->ads_auth_context === 'direct' && $c->account_id === $row->customer_id, 409);
            DB::table('ra_ads_agency_requests')->where('id', $id)->where('status', 'pending')->update([
                'status' => 'reviewed', 'decided_by' => $actor, 'decided_at' => now(), 'updated_at' => now()]);
            RaMarketing::audit($row->ra_shop_id, $actor, 'marketing.ads_agency_reviewed', ['request' => $id]);
        });
    }
}
