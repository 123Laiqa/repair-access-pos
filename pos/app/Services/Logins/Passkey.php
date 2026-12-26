<?php

namespace App\Services\Logins;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Checks that the person really used their fingerprint, face or screen lock on a device they added (WebAuthn). */
final class Passkey
{
    private const SESSION = 'ra_logins_challenge';
    public const ALGS = [-7, -257]; // ES256, RS256

    /** One question, good for one answer within two minutes. */
    public static function challenge(Request $r): string
    {
        $c = self::enc(random_bytes(32));
        $r->session()->put(self::SESSION, ['c' => $c, 'until' => now()->addMinutes(2)->getTimestamp()]);

        return $c;
    }

    /** A new passkey: right question, right address, person checked, and the key is one we can use. */
    public static function made(Request $r, string $client, string $auth, string $key, int $alg): void
    {
        self::client($r, $client, 'webauthn.create');
        self::flags($r, $auth);
        $k = openssl_pkey_get_public(self::pem($key));
        $type = $k ? openssl_pkey_get_details($k) : null;
        if (!in_array($alg, self::ALGS, true) || !$type || $type['type'] !== ($alg === -7 ? OPENSSL_KEYTYPE_EC : OPENSSL_KEYTYPE_RSA)) self::no();
    }

    /** @return int the passkey's use counter */
    public static function used(Request $r, object $device, string $client, string $auth, string $sig): int
    {
        self::client($r, $client, 'webauthn.get');
        $count = self::flags($r, $auth);
        $signed = self::dec($auth).hash('sha256', self::dec($client), true);
        if (openssl_verify($signed, self::dec($sig), self::pem($device->public_key), OPENSSL_ALGO_SHA256) !== 1) self::no();
        // A counter that goes backwards means a copied key. Synced passkeys always say 0.
        if (($count || $device->sign_count) && $count <= (int) $device->sign_count) self::no();

        return $count;
    }

    private static function client(Request $r, string $client, string $type): void
    {
        $asked = $r->session()->pull(self::SESSION);
        $d = json_decode(self::dec($client), true);
        $host = is_array($d) ? parse_url((string) ($d['origin'] ?? '')) : [];
        $origin = ($host['host'] ?? '') === self::host($r) && (($host['scheme'] ?? '') === 'https' || app()->environment('local', 'testing'));
        if (!is_array($asked) || $asked['until'] < now()->getTimestamp() || !is_array($d) || ($d['type'] ?? '') !== $type
            || !hash_equals($asked['c'], (string) ($d['challenge'] ?? '')) || !$origin || ($d['crossOrigin'] ?? false)) self::no();
    }

    private static function flags(Request $r, string $auth): int
    {
        $a = self::dec($auth);
        if (strlen($a) < 37 || !hash_equals(hash('sha256', self::host($r), true), substr($a, 0, 32))) self::no();
        if ((ord($a[32]) & 5) !== 5) self::no(); // present, and checked by the device

        return unpack('N', substr($a, 33, 4))[1];
    }

    /** The address in the person's browser, also when a shop's own address passes the request on to us. */
    public static function host(Request $r): string
    {
        return strtolower($r->getHost());
    }

    private static function pem(string $key): string
    {
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(self::dec($key)), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    public static function dec(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), false);
    }

    private static function enc(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function no(): never
    {
        throw ValidationException::withMessages(['device' => 'Your device could not be checked. Please try again.']);
    }
}
