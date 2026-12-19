<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The shop's default pos@<main domain> mailbox (owner's list, 18 Dec 2026, item 1).
 *
 * - inboxFirst(): the Mailbox button opens the inbox of the default mailbox; mailbox list, signatures and templates
 *   sit behind a Settings link. Switch: RA_EMAIL_INBOX_FIRST.
 * - requestDefault(): asks for pos@<main domain> when a shop signs up (and for existing shops by command). It goes
 *   through the normal Email Management request, so while RA_EMAIL_PROVISIONING_ENABLED is off it is saved as
 *   "Waiting: not set up yet" and nothing is created on the hosting. Switch: RA_EMAIL_DEFAULT_POS_MAILBOX.
 */
final class RaPosMailbox
{
    public const LOCAL_PART = 'pos';

    public static function inboxFirst(): bool
    {
        return RaBusinessEmail::enabled() && (bool) config('ra_business_email.inbox_first');
    }

    public static function defaultOn(): bool
    {
        return RaBusinessEmail::enabled() && (bool) config('ra_business_email.default_pos_mailbox');
    }

    /** The domain the shop signed up with, if the trial signup recorded one. */
    public static function signupDomain(int $shop): ?string
    {
        if (!Schema::hasTable('ra_trial_signups') || !Schema::hasColumn('ra_trial_signups', 'domain')) return null;
        $d = strtolower(trim((string) DB::table('ra_trial_signups')->where('ra_shop_id', $shop)->whereNotNull('domain')->orderBy('id')->value('domain'), " .\t"));
        $d = preg_replace('/^(www|pos|testweb|superadmin)\./', '', $d);
        return preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $d) ? $d : null;
    }

    /** Main domain: the signup domain when there is one, otherwise the first registered website domain. */
    public static function mainDomain(int $shop): ?string
    {
        return self::signupDomain($shop) ?? (RaEmailManagement::verifiedDomains($shop)[0] ?? (RaEmailManagement::shopDomains($shop)[0] ?? null));
    }

    /** pos@<main domain>, or null when the shop has no domain yet. */
    public static function address(int $shop): ?string
    {
        $d = self::mainDomain($shop);
        return $d ? self::LOCAL_PART.'@'.$d : null;
    }

    /**
     * The mailbox the Mailbox button opens for this person: pos@ first, otherwise the first connected mailbox they
     * can use. Null when none is connected.
     */
    public static function openFor(User $u, $boxes): ?object
    {
        $connected = collect($boxes)->where('status', 'connected')->values();
        if ($connected->isEmpty()) return null;
        $pos = self::address((int) $u->ra_shop_id);
        return ($pos ? $connected->first(fn ($b) => strtolower($b->email) === $pos) : null)
            ?? $connected->first(fn ($b) => str_starts_with(strtolower($b->email), self::LOCAL_PART.'@'))
            ?? $connected->first();
    }

    /**
     * Ask for pos@<main domain> for a shop. Safe to repeat: the same request key is used every time, so it is never
     * created twice. Returns the request row, or null when the switch is off or the shop has no domain or owner.
     */
    public static function requestDefault(int $shop, bool $resetExisting = false): ?object
    {
        if (!self::defaultOn()) return null;
        $domain = self::mainDomain($shop);
        $owner = User::query()->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first();
        if (!$domain || !$owner) return null;
        $address = self::LOCAL_PART.'@'.$domain;
        if (DB::table('ra_business_mailboxes')->where('ra_shop_id', $shop)->where('email', $address)->exists()) return null;
        $key = 'pos-default-'.str_pad((string) $shop, 10, '0', STR_PAD_LEFT);
        return app(RaEmailManagement::class)->requestAddress($owner, self::LOCAL_PART, $domain, $key, true, null, $resetExisting);
    }

    /** Called after a trial signup creates the shop. Never blocks or fails the signup. */
    public static function afterSignup(int $shop): void
    {
        if (!self::defaultOn()) return;
        try {
            self::requestDefault($shop);
        } catch (\Throwable $e) {
            Log::warning('Default pos@ mailbox request was not saved', ['shop' => $shop, 'error' => Str::limit($e->getMessage(), 200)]);
        }
    }
}
