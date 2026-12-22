<?php

namespace App\Services;

use App\Services\Insights\RaGoogleInsights;
use App\Support\RaFrontendSites;
use App\Support\RaPortalHosts;
use App\Support\RaStaffPortalOrigin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One Google sign-in flow for every service and every POS address.
 *
 * Start (shop's own POS address): the session keeps who is connecting what; Google gets an encrypted state holding only
 * the POS address to return to. Central callback (one fixed address): opens the state, checks the address is still one
 * of ours and passes the one-time code on; it needs no sign-in and saves nothing. Return (shop's own POS address): the
 * same signed-in owner, in the same browser session, finishes the exchange. A code brought by anyone else is refused.
 */
final class RaGoogleConnect
{
    public const SESSION = 'ra_google_connect';
    public const SERVICES = ['drive', 'insights', 'business', 'ads'];

    public static function on(): bool
    {
        return (bool) config('ra_google_connect.enabled');
    }

    /**
     * OAuth client for a service: its own keys when both are set, otherwise the shared Google sign-in app from
     * Super Admin > Accounts. @return array{0:string,1:string}
     */
    public static function client(?string $id, ?string $secret): array
    {
        if (trim((string) $id) !== '' && trim((string) $secret) !== '') return [trim((string) $id), trim((string) $secret)];
        return [RaGoogleDrive::clientId(), RaGoogleDrive::clientSecret()];
    }

    /** The one redirect URI registered in Google Cloud. It is the Drive address on the staff host, which was registered first. */
    public static function callbackUrl(): string
    {
        $set = trim((string) config('ra_google_connect.callback_url'));
        if ($set !== '') return $set;
        $staff = RaPortalHosts::host(RaPortalHosts::STAFF);
        return RaPortalHosts::enabled() && $staff !== '' ? 'https://'.$staff.'/pos/google-drive/callback' : route('ra.google-drive.callback');
    }

    /** Only the staff address, an active registered shop address, or this install's own address may receive a code. */
    public static function allowedHost(string $host): bool
    {
        $host = RaFrontendSites::normalise($host);
        if ($host === '') return false;
        if (RaPortalHosts::enabled()) {
            if ($host === RaPortalHosts::host(RaPortalHosts::STAFF)) return true;
        } elseif ($host === strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))) {
            return true;
        }
        if ($host === RaStaffPortalOrigin::PUBLIC_HOST && RaFrontendSites::legacyUnsignedAllowed()) return true;
        return RaFrontendSites::activeByHost($host) !== null;
    }

    /** Sends the signed-in owner to Google. The caller has already checked who they are and that the service is on. */
    public static function begin(Request $r, string $service, array $extra = []): RedirectResponse
    {
        abort_unless(in_array($service, self::SERVICES, true) && self::ready($service), 409, 'This Google service is not switched on yet.');
        $host = RaFrontendSites::normalise($r->getHost());
        abort_unless(self::allowedHost($host), 409, 'Open your POS on its normal address and try again.');
        $exp = now()->addMinutes((int) config('ra_google_connect.state_minutes', 15))->timestamp;
        $state = Crypt::encryptString(json_encode(['p' => 'google-connect', 'n' => Str::random(40), 'h' => $host, 'e' => $exp]));
        $r->session()->put(self::SESSION, ['state' => hash('sha256', $state), 'service' => $service, 'shop' => (int) $r->user()->ra_shop_id,
            'user' => (int) $r->user()->id, 'exp' => $exp] + $extra);
        $to = self::callbackUrl();
        return redirect()->away(match ($service) {
            'drive' => app(RaGoogleDrive::class)->authUrl($to, $state),
            'insights' => app(RaGoogleInsights::class)->authUrl($state, $to),
            'business' => RaGbpApi::authUrl($state, $to),
            'ads' => RaMarketing::adsClient()->authUrl($state, $to),
        })->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    private static function open(mixed $state): ?array
    {
        if (!is_string($state) || $state === '' || strlen($state) > 2000) return null;
        try {
            $s = json_decode(Crypt::decryptString($state), true);
        } catch (\Throwable) {
            return null;
        }
        return is_array($s) && ($s['p'] ?? '') === 'google-connect' ? $s : null;
    }

    /** True for any state this flow made, even an expired one. */
    public static function isOurState(mixed $state): bool
    {
        return self::open($state) !== null;
    }

    /** The POS address inside a state we made, or null when it is not ours, has expired or points somewhere we do not serve. */
    public static function hostFromState(mixed $state): ?string
    {
        $s = self::open($state);
        if (!$s || (int) ($s['e'] ?? 0) < now()->timestamp) return null;
        $host = (string) ($s['h'] ?? '');
        return self::allowedHost($host) ? $host : null;
    }

    /** Takes the pending sign-in out of the session (single use) and checks it belongs to this person, shop and state. */
    public static function claim(Request $r): ?array
    {
        $s = $r->session()->pull(self::SESSION);
        $state = $r->query('state');
        return is_array($s) && is_string($state) && hash_equals((string) $s['state'], hash('sha256', $state)) && (int) $s['exp'] >= now()->timestamp
            && (int) $s['shop'] === (int) $r->user()->ra_shop_id && (int) $s['user'] === (int) $r->user()->id && self::ready((string) $s['service']) ? $s : null;
    }

    /** True when the service is switched on, uses real Google (not sample mode) and has sign-in keys. */
    public static function ready(string $service): bool
    {
        return match ($service) {
            'drive' => RaGoogleDrive::available() && RaGoogleDrive::configured(),
            'insights' => RaGoogleInsights::enabled() && !RaGoogleInsights::fake() && !in_array('', RaGoogleInsights::client(), true),
            'business' => RaGbpApi::enabled() && Schema::hasTable('ra_gbp_connections'),
            'ads' => RaMarketing::adsOn() && RaMarketing::adsClient()->name() === 'google' && !in_array('', self::client(config('ra_marketing.google_ads.client_id'), config('ra_marketing.google_ads.client_secret')), true),
            default => false,
        };
    }

    /** What each card shows: connected, the account or website it reads, and the last problem. */
    public static function status(int $shop): array
    {
        $row = fn (string $table, array $where = []) => Schema::hasTable($table) ? DB::table($table)->where('ra_shop_id', $shop)->where($where)->first() : null;
        $drive = $row('ra_google_drive_connections');
        $ins = $row('ra_google_insights_connections', ['status' => 'active', 'provider' => 'google']);
        $gbp = $row('ra_gbp_connections', ['status' => 'active']);
        $ads = $row('ra_marketing_connections', ['platform' => 'google_ads', 'status' => 'active', 'provider' => 'google']);
        return [
            'drive' => ['connected' => (bool) $drive, 'detail' => $drive->account_email ?? null, 'problem' => $drive->last_error ?? null],
            'insights' => ['connected' => (bool) $ins, 'detail' => $ins ? (implode(' · ', array_filter([$ins->ga_property_name, $ins->sc_site])) ?: 'Choose your website to finish') : null, 'problem' => $ins->last_error ?? null],
            'business' => ['connected' => (bool) $gbp, 'detail' => null, 'problem' => null],
            'ads' => ['connected' => (bool) $ads, 'detail' => $ads->account_name ?? null, 'problem' => $ads->last_error ?? null],
        ];
    }

    /**
     * Google's revoke removes everything the account allowed this sign-in app, not one service. So when a shop
     * disconnects one service while another is still connected, the saved keys are deleted here but not revoked at Google.
     */
    public static function mayRevoke(int $shop, string $service, ?int $branch = null): bool
    {
        foreach (self::status($shop) as $key => $s) if ($key !== $service && $s['connected']) return false;
        return !Schema::hasTable('ra_google_calendar_links') || !DB::table('ra_google_calendar_links')->where('ra_shop_id', $shop)
            ->when($service === 'calendar', fn ($q) => $q->where('ra_branch_id', '!=', $branch))->exists();
    }
}
