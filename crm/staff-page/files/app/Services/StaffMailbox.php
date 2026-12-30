<?php

namespace App\Services;

use App\Models\PosInstallation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Work mailboxes on our own domain. The POS holds the hosting connection, so this server asks it with a signed call. A password is passed on and never kept. */
final class StaffMailbox
{
    public const DOMAIN = 'repairagent.uk';

    /** The part before the @ when this is one of our work addresses. */
    public static function name(string $email): ?string
    {
        return str_ends_with(strtolower($email), '@'.self::DOMAIN) ? strtolower(strstr($email, '@', true)) : null;
    }

    public static function create(string $name, string $password, string $by): ?string { return self::call('', $name, $password, $by); }

    public static function password(string $name, string $password, string $by): ?string { return self::call('/password', $name, $password, $by); }

    /** Null when it worked, otherwise what to tell the person. */
    private static function call(string $path, string $name, string $password, string $by): ?string
    {
        $inst = PosInstallation::where('active', true)->whereNotNull('base_url')->where('base_url', '!=', '')->orderBy('id')->first();
        if (!$inst) return 'The mail server isn\'t connected.';
        $path = '/api/v1/staff-mailboxes'.$path; $body = json_encode(['name' => $name, 'password' => $password, 'by' => $by]); $ts = (string) time();
        try {
            $r = Http::connectTimeout(5)->timeout(40)->withoutRedirecting()->withHeaders(['X-RA-Installation' => $inst->key, 'X-RA-Timestamp' => $ts, 'Accept' => 'application/json',
                'X-RA-Signature' => hash_hmac('sha256', "$ts\nPOST\n$path\n".hash('sha256', $body), $inst->shared_secret)])->withBody($body, 'application/json')->post(rtrim($inst->base_url, '/').$path);
        } catch (ConnectionException) { return 'The mail server didn\'t answer. Check whether the mailbox is there before trying again.'; }
        if ($r->successful()) return null;
        return in_array($r->status(), [404, 409, 422, 503], true) && is_string($r->json('message')) && $r->json('message') !== '' ? $r->json('message') : 'The mail server can\'t do this right now.';
    }
}
