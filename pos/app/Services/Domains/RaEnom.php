<?php

namespace App\Services\Domains;

use App\Services\RaHostingAutoSetup;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/** eNom reseller API: settings, connection check, availability, registration. Off by default; see config/ra_enom.php. */
final class RaEnom
{
    public static function installed(): bool
    {
        return Schema::hasTable('ra_enom_settings') && Schema::hasTable('ra_domain_orders');
    }

    /** The switch in the server .env. While off, nothing here sends a request. */
    public static function enabled(): bool
    {
        return config('ra_enom.enabled') === true && self::installed();
    }

    public static function settings(): ?object
    {
        return self::installed() ? DB::table('ra_enom_settings')->orderBy('id')->first() : null;
    }

    /** Public signup offers "buy a new domain" only with the switch on and the current connection verified. */
    public static function signupOpen(): bool
    {
        $s = self::settings();
        return self::enabled() && $s && $s->reseller_uid && $s->api_token_encrypted && $s->last_verified_at
            && $s->last_verified_environment === $s->environment;
    }

    /** Every condition for a real (charged) registration. */
    public static function realRegistrationsAllowed(): bool
    {
        $s = self::settings();
        return self::signupOpen() && config('ra_enom.real_registrations') === true && $s->environment === 'live'
            && (bool) $s->real_registrations_authorised && $s->test_signup_ok_at !== null;
    }

    /** Why a Super Admin cannot authorise real registrations yet, or null. */
    public static function authoriseProblem(): ?string
    {
        $s = self::settings();
        if (!self::enabled()) return 'eNom is switched off on the server (RA_ENOM_ENABLED).';
        if (config('ra_enom.real_registrations') !== true) return 'Real registrations are switched off on the server (RA_ENOM_REAL_REGISTRATIONS).';
        if (!$s || $s->environment !== 'live') return 'Switch the connection to live first.';
        if (!$s->last_verified_at || $s->last_verified_environment !== 'live') return 'Verify the live connection first.';
        if (!$s->test_signup_ok_at) return 'Run a test-mode signup first.';
        return null;
    }

    private function call(string $command, array $params = []): \SimpleXMLElement
    {
        if (!self::enabled()) throw new RuntimeException('eNom is switched off.');
        $s = self::settings();
        if (!$s || !$s->reseller_uid || !$s->api_token_encrypted) throw new RuntimeException('eNom reseller details are not entered.');
        $url = (string) config('ra_enom.endpoints.'.($s->environment === 'live' ? 'live' : 'test'));
        $r = Http::timeout((int) config('ra_enom.timeout', 30))->asForm()->post($url, ['command' => $command, 'uid' => $s->reseller_uid,
            'pw' => Crypt::decryptString($s->api_token_encrypted), 'responsetype' => 'xml'] + $params);
        if (!$r->successful()) throw new RuntimeException('eNom answered HTTP '.$r->status().'.');
        $xml = @simplexml_load_string($r->body());
        if ($xml === false) throw new RuntimeException('eNom gave an answer that could not be read.');
        if ((int) ($xml->ErrCount ?? 0) > 0) {
            throw new RuntimeException('eNom: '.mb_substr(trim((string) ($xml->errors->Err1 ?? 'error')), 0, 200));
        }
        return $xml;
    }

    public static function split(string $domain): array
    {
        $parts = explode('.', $domain, 2);
        return [$parts[0], $parts[1] ?? ''];
    }

    /** Super Admin: checks the saved details against the chosen environment. Reads only (account balance). */
    public function verify(int $actorId): array
    {
        $s = self::settings();
        try {
            $this->call('GetBalance');
            DB::table('ra_enom_settings')->where('id', $s->id)->update(['last_verified_at' => now(), 'last_verified_environment' => $s->environment,
                'last_verify_message' => 'Connected ('.$s->environment.').', 'updated_at' => now()]);
            RaHostingAutoSetup::audit($actorId, null, 'enom.verified', ['environment' => $s->environment]);
            return ['ok' => true, 'message' => 'Connected to eNom ('.$s->environment.').'];
        } catch (Throwable $e) {
            DB::table('ra_enom_settings')->where('id', $s->id)->update(['last_verified_at' => null, 'last_verify_message' => mb_substr($e->getMessage(), 0, 300), 'updated_at' => now()]);
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** true available, false taken, null unknown. Only when the signup path is open. */
    public function available(string $domain): ?bool
    {
        if (!self::signupOpen()) return null;
        [$sld, $tld] = self::split($domain);
        try {
            $xml = $this->call('Check', ['sld' => $sld, 'tld' => $tld]);
            $code = (string) ($xml->RRPCode ?? '');
            return $code === '210' ? true : ($code === '211' ? false : null);
        } catch (Throwable $e) {
            Log::warning('eNom check failed', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Records the shop's new-domain request at provisioning. In test mode it registers in eNom's test system
     * (no money). In live mode it registers only when every real-registration condition holds; otherwise the
     * order waits for authorisation. Safe to repeat: one order per signup.
     */
    public function orderForSignup(object $signup): ?object
    {
        if (!self::signupOpen() || !$signup->domain) return null;
        DB::table('ra_domain_orders')->insertOrIgnore(['ra_trial_signup_id' => $signup->id, 'ra_shop_id' => $signup->ra_shop_id,
            'domain' => $signup->domain, 'environment' => self::settings()->environment, 'status' => 'requested', 'created_at' => now(), 'updated_at' => now()]);
        $o = DB::table('ra_domain_orders')->where('ra_trial_signup_id', $signup->id)->first();
        if ($o->status !== 'requested') return $o;
        $live = $o->environment === 'live';
        if ($live && !self::realRegistrationsAllowed()) {
            DB::table('ra_domain_orders')->where('id', $o->id)->update(['status' => 'awaiting_authorisation',
                'last_message' => 'Real registrations are not authorised. Nothing was bought.', 'updated_at' => now()]);
            return DB::table('ra_domain_orders')->find($o->id);
        }
        [$sld, $tld] = self::split($o->domain);
        try {
            $xml = $this->call('Purchase', ['sld' => $sld, 'tld' => $tld, 'NumYears' => (int) config('ra_enom.years', 1)]);
            DB::table('ra_domain_orders')->where('id', $o->id)->update(['status' => $live ? 'registered' : 'test_registered',
                'provider_ref' => (string) ($xml->OrderID ?? ''), 'last_message' => $live ? 'Registered.' : 'Registered in eNom test mode (no charge).', 'updated_at' => now()]);
            if (!$live) DB::table('ra_enom_settings')->update(['test_signup_ok_at' => now(), 'updated_at' => now()]);
            RaHostingAutoSetup::audit(null, $o->ra_shop_id, $live ? 'enom.registered' : 'enom.test_registered', ['order' => $o->id]);
        } catch (Throwable $e) {
            DB::table('ra_domain_orders')->where('id', $o->id)->update(['status' => 'failed', 'last_message' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now()]);
        }
        return DB::table('ra_domain_orders')->find($o->id);
    }
}
