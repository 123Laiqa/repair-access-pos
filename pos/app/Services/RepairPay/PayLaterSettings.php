<?php

namespace App\Services\RepairPay;

use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Validation\ValidationException;

/** The shop's own Klarna or Clearpay account for repair payment links. */
final class PayLaterSettings
{
    public const PROVIDERS = ['klarna' => 'Klarna', 'clearpay' => 'Clearpay'];

    public static function on(string $provider): bool
    {
        return isset(self::PROVIDERS[$provider]) && (bool) config("ra_pay_later.$provider.enabled") && Schema::hasTable('ra_pay_later_settings');
    }

    public static function row(int $shop, string $provider): ?object
    {
        return self::on($provider) ? DB::table('ra_pay_later_settings')->where('ra_shop_id', $shop)->where('provider', $provider)->first() : null;
    }

    /** Settings only when the switch is on and the shop ticked "offer". */
    public static function offered(int $shop, string $provider): ?object
    {
        $s = self::row($shop, $provider);
        return $s && $s->enabled ? $s : null;
    }

    public static function http(string $provider, object $s)
    {
        $base = $s->sandbox ? config("ra_pay_later.$provider.sandbox_api") : config("ra_pay_later.$provider.api");
        $h = Http::baseUrl($base)->timeout(20)->acceptJson()->asJson()->withBasicAuth($s->account_id, Crypt::decryptString($s->secret_encrypted));
        return $provider === 'clearpay' ? $h->withUserAgent((string) config('ra_pay_later.clearpay.user_agent')) : $h;
    }

    /** A read-only call to prove the credentials before saving. */
    public static function check(string $provider, object $s): void
    {
        try {
            $r = $provider === 'klarna'
                ? self::http($provider, $s)->get('/ordermanagement/v1/orders/ra-credential-check')
                : self::http($provider, $s)->get('/v2/configuration');
        } catch (\Throwable) {
            throw ValidationException::withMessages(['secret' => 'Couldn\'t reach '.self::PROVIDERS[$provider].'. Try again in a minute.']);
        }
        // Klarna answers 404 for an unknown order once the credentials are accepted.
        if (in_array($r->status(), [401, 403], true) || ($provider === 'clearpay' && !$r->successful()) || ($provider === 'klarna' && !in_array($r->status(), [200, 404], true))) {
            throw ValidationException::withMessages(['secret' => self::PROVIDERS[$provider].' did not accept these details. Check the sandbox tick matches the keys.']);
        }
    }

    public static function money(int $pence): string
    {
        return number_format($pence / 100, 2, '.', '');
    }
}
