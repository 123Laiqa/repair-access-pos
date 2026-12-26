<?php

namespace App\Services;

use App\Models\User;
use App\Services\AgentPro\EvaVoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * POS Shutdown (26 Dec 2026), on top of the Privacy Lock: the owner picks what the website (and, for a trade
 * shop, orders from invited shops) does meanwhile, and can reopen three ways, each enough on its own:
 * support with the backup code, our website with the owner's sign-in, or our website with the backup code.
 * An owner with two-step sign-in needs that as well as the password, or the backup code. No second person approves.
 * The backup code ("passcode" in the code) is emailed at sign-up, never when the shop is shut down (owner, 26 Dec).
 */
class RaShutdown
{
    public const WEBSITE = [
        'pause' => 'Keep website visible, pause new transactions (recommended)',
        'open' => 'Keep website fully operational, including bookings',
        'offline' => 'Take website offline too',
    ];
    public const TRADE = [
        'receive' => 'Keep receiving invited-shop orders in the background while my POS is unavailable',
        'pause' => 'Pause receiving new orders from invited shops until POS is restored',
    ];
    public const PAUSED = 'This shop is not taking new bookings or orders online at the moment. Please try again later.';
    public const TRADER_PAUSED = 'This trader is temporarily unavailable to accept orders.';
    /** No 0/O, 1/I/L: easy to read out on the phone. */
    private const LETTERS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function __construct(private RaPrivacyLock $locks) {}

    public static function on(int $shop): bool
    {
        return $shop > 0 && EvaVoice::named((string) config('ra_privacy_lock.shutdown_shops'), $shop) && self::ready();
    }

    /** Is the public Reopen page in use at all? */
    public static function anywhere(): bool
    {
        return !in_array(trim((string) config('ra_privacy_lock.shutdown_shops')), ['', '0'], true) && self::ready();
    }

    private static function ready(): bool
    {
        return Schema::hasTable('ra_shutdown_settings');
    }

    /** The owner themselves: never staff, managers, support visits or a borrowed sign-in. */
    public static function for(?object $u): bool
    {
        return $u && $u->ra_shop_id && $u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->ra_support_grant_id && self::on((int) $u->ra_shop_id);
    }

    public static function settings(int $shop): object
    {
        return DB::table('ra_shutdown_settings')->where('ra_shop_id', $shop)->first()
            ?? (object) ['website_mode' => 'pause', 'trade_mode' => 'receive', 'skip_choice' => false, 'passcode_hash' => null, 'passcode_made_at' => null];
    }

    public static function trades(int $shop): bool
    {
        return RaTradeInvites::enabled() && RaTradeInvites::isTrader($shop);
    }

    /** Counts for the summary, on top of the Privacy Lock's own. */
    public function impact(int $shop): array
    {
        $n = fn (string $table, callable $q) => Schema::hasTable($table) ? $q(DB::table($table))->count() : 0;

        return $this->locks->impact($shop) + [
            'web_orders' => $n('ra_storefront_requests', fn ($q) => $q->where('ra_shop_id', $shop)->where('status', 'pending')),
            'payments' => $n('ra_stripe_payment_attempts', fn ($q) => $q->where('ra_shop_id', $shop)->whereIn('status', ['initiating', 'checkout_pending', 'reconciliation_required'])),
            'phones' => $n('ra_mobile_sessions', fn ($q) => $q->where('ra_shop_id', $shop)->whereNull('revoked_at')->where('expires_at', '>', now())),
            'branches' => DB::table('ra_branches')->where('ra_shop_id', $shop)->whereNull('deleted_at')->orderBy('id')->pluck('name')->all(),
            'live_support' => $n('ra_live_support_sessions', fn ($q) => $q->where('ra_shop_id', $shop)->whereIn('status', ['waiting', 'live'])),
            'trade_orders' => $n('ra_trade_orders', fn ($q) => $q->where('trader_shop_id', $shop)->where('status', 'requested')),
            'invited_shops' => $n('ra_trade_shop_links', fn ($q) => $q->where('trader_shop_id', $shop)),
        ];
    }

    public function saveSettings(User $owner, array $d): void
    {
        $now = ['website_mode' => $d['website_mode'], 'trade_mode' => $d['trade_mode'] ?? 'receive', 'skip_choice' => (bool) ($d['skip_choice'] ?? false)];
        DB::table('ra_shutdown_settings')->updateOrInsert(['ra_shop_id' => $owner->ra_shop_id], $now + ['updated_by' => $owner->id, 'updated_at' => now(), 'created_at' => now()]);
        $this->locks->audit((int) $owner->ra_shop_id, $owner->id, 'shutdown.preferences_saved', $now);
    }

    /** Password, plus the authenticator code when the account uses one. */
    public function checkOwner(User $owner, string $password, ?string $code): void
    {
        $fail = Hash::check($password, (string) $owner->password) ? null : 'password';
        if (!$fail && $owner->hasMfa() && !$this->secondStep($owner, (string) $code)) $fail = 'code';
        if (!$fail) return;
        $this->locks->audit((int) $owner->ra_shop_id, $owner->id, 'privacy_lock.reauth_failed', ['step' => $fail]);
        throw ValidationException::withMessages(['password' => $owner->hasMfa() ? 'Password or code did not match.' : 'Password did not match.']);
    }

    /** An authenticator code, or one of the recovery codes saved when it was set up. */
    private function secondStep(User $u, string $code): bool
    {
        $code = strtoupper(preg_replace('/\s+/', '', $code) ?? '');
        if (preg_match('/^\d{6}$/', $code)) return $this->locks->checkTotp($u, $code);
        $hashes = (array) $u->mfa_recovery_codes;
        $h = hash('sha256', $code);
        if ($code === '' || !in_array($h, $hashes, true)) return false;
        $u->forceFill(['mfa_recovery_codes' => array_values(array_diff($hashes, [$h]))])->save();

        return true;
    }

    public function shut(User $owner, string $website, string $trade, ?string $reason): object
    {
        abort_unless(self::for($owner), 403);
        $shop = (int) $owner->ra_shop_id;
        if (!self::settings($shop)->passcode_hash) throw ValidationException::withMessages(['password' => 'Get your backup code first. It is how you reopen if you forget your sign-in.']);
        if ($already = DB::table('ra_shop_locks')->where('active_shop_id', $shop)->first()) return $already;
        $lock = $this->locks->close($owner, $website === 'offline', $reason, ['website_mode' => $website, 'trade_mode' => self::trades($shop) ? $trade : null]);
        $users = DB::table('users')->where('ra_shop_id', $shop)->pluck('id');
        DB::table('users')->whereIn('id', $users)->update(['remember_token' => null]);
        foreach (['ra_mobile_sessions' => ['revoke_reason' => 'shutdown'], 'ra_mfa_trusted_devices' => []] as $table => $why) {
            if (Schema::hasTable($table)) DB::table($table)->whereIn('user_id', $users)->whereNull('revoked_at')->update($why + ['revoked_at' => now(), 'updated_at' => now()]);
        }
        $this->locks->audit($shop, $owner->id, 'shutdown.choices', ['lock_id' => $lock->id, 'website' => $website, 'trade' => $lock->trade_mode]);
        $this->mail($owner, 'Your POS is shut down',
            "Your POS was shut down at ".now('Europe/London')->format('j M Y H:i').".\n\n"
            ."Nothing has been deleted. Website: ".self::WEBSITE[$website].".\n\nTo reopen it, go to ".route('ra.reopen')." and use your backup code or your owner sign-in. "
            ."Or contact support and give them your backup code.\n\nFor your safety the backup code is not in this email.\n\nIf you did not do this, contact support straight away.");

        return $lock;
    }

    /** A new shop's first owner gets the backup code by email, once. Never replaces one that is already there. */
    public static function signUp(User $owner): void
    {
        $shop = (int) $owner->ra_shop_id;
        if ($owner->ra_role !== 'owner' || !self::on($shop) || DB::table('ra_shutdown_settings')->where('ra_shop_id', $shop)->whereNotNull('passcode_made_at')->exists()
            || DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('id', '!=', $owner->id)->exists()) return;
        app(self::class)->newPasscode($owner, true);
    }

    /** The shop's backup code: emailed to the owner and shown once. Replaces the one before. */
    public function newPasscode(User $owner, bool $signUp = false): string
    {
        $code = self::newCode();
        DB::table('ra_shutdown_settings')->updateOrInsert(['ra_shop_id' => $owner->ra_shop_id],
            ['passcode_hash' => self::hash($code), 'passcode_made_at' => now(), 'updated_by' => $owner->id, 'updated_at' => now()]);
        $this->locks->audit((int) $owner->ra_shop_id, $owner->id, 'shutdown.passcode_made', $signUp ? ['at' => 'sign-up'] : []);
        $sent = $this->mail($owner, 'Your POS backup code', "Your backup code: {$code}\n\nYou can shut your POS down at any time. This code opens it again, even if you forget your sign-in.\n\n"
            ."Keep it somewhere safe and private. It works once.".($signUp ? '' : " The code you had before no longer works.\n\nIf you did not ask for this, contact support."));
        // Nobody has seen a code that was not sent and not shown, so the shop is asked to make one instead.
        if ($signUp && !$sent) DB::table('ra_shutdown_settings')->where('ra_shop_id', $owner->ra_shop_id)->update(['passcode_hash' => null, 'passcode_made_at' => null]);

        return $code;
    }

    // ---------- Reopening ----------

    /** The lock this passcode opens, or null. $shop limits it to one shop on that shop's own address. */
    public function byPasscode(string $code, ?int $shop = null): ?object
    {
        $code = self::clean($code);
        if (strlen($code) !== 12) return null;
        $h = self::hash($code);
        $q = fn () => DB::table('ra_shop_locks')->whereNotNull('active_shop_id')->whereNotNull('website_mode')->when($shop, fn ($q) => $q->where('ra_shop_id', $shop));
        if ($lock = $q()->where('passcode_hash', $h)->first()) return $lock;
        $saved = DB::table('ra_shutdown_settings')->where('passcode_hash', $h)->value('ra_shop_id');

        return $saved ? $q()->where('ra_shop_id', $saved)->first() : null;
    }

    public function reopenByPasscode(string $code, ?int $shop = null, ?User $staff = null): ?object
    {
        $lock = $this->byPasscode($code, $shop);

        return $lock ? $this->reopen($lock, $staff ? 'support' : 'passcode', $staff?->id, self::hash(self::clean($code))) : null;
    }

    /** Our website with the owner's own sign-in. Same answer for every kind of failure. */
    public function reopenByLogin(string $email, string $password, ?string $code, ?int $shop = null): object
    {
        $u = \App\Http\Controllers\RaAccountController::userFor($email);
        $right = $u && Hash::check($password, (string) $u->password) && $u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->ra_support_grant_id
            && (!$shop || (int) $u->ra_shop_id === $shop);
        if (!$right) throw ValidationException::withMessages(['email' => 'Those details did not match a shop owner.']);
        if ($u->hasMfa() && !$this->secondStep($u, (string) $code)) {
            $this->locks->audit((int) $u->ra_shop_id, $u->id, 'shutdown.reopen_failed', ['how' => 'login', 'step' => 'code']);
            throw ValidationException::withMessages(['code' => trim((string) $code) === '' ? 'Type the code from your authenticator app too, or use your backup code above.' : 'That authenticator code did not work. You can use your backup code above instead.']);
        }
        $lock = DB::table('ra_shop_locks')->where('active_shop_id', $u->ra_shop_id)->first();
        if (!$lock) throw ValidationException::withMessages(['email' => 'Your POS is not shut down. You can sign in as usual.']);
        if ($lock->website_mode === null) throw ValidationException::withMessages(['email' => 'This lock can only be opened by support. Please contact support.']);

        return $this->reopen($lock, 'login', $u->id);
    }

    private function reopen(object $lock, string $how, ?int $who, ?string $used = null): ?object
    {
        $done = DB::table('ra_shop_locks')->where('id', $lock->id)->whereNotNull('active_shop_id')->update([
            'status' => 'restored', 'active_shop_id' => null, 'passcode_hash' => null, 'restored_how' => $how, 'restored_by' => $who, 'restored_at' => now(), 'updated_at' => now(),
        ]);
        RaPrivacyLock::flush();
        if (!$done) return null;
        $shop = (int) $lock->ra_shop_id;
        // A saved passcode works once too.
        if ($used) DB::table('ra_shutdown_settings')->where('ra_shop_id', $shop)->where('passcode_hash', $used)->update(['passcode_hash' => null, 'passcode_made_at' => null, 'updated_at' => now()]);
        $this->locks->audit($shop, $who, 'shutdown.reopened', ['lock_id' => $lock->id, 'how' => $how]);
        $this->locks->notifyOwners($shop, 'Your POS is open again', "Your POS was reopened at ".now('Europe/London')->format('j M Y H:i').' '
            .['login' => "with the owner's sign-in on our website", 'passcode' => 'with the backup code on our website', 'support' => 'by support, with the backup code'][$how]
            .".\n\nEverything is as you left it. Everyone needs to sign in again.\n\n".($used ? "Your backup code is used up. Get a new one under Shut down my POS.\n\n" : '')."If this was not you, sign in, shut it down again and change your password, then contact support.");

        return DB::table('ra_shop_locks')->find($lock->id);
    }

    // ---------- helpers ----------

    private static function newCode(): string
    {
        $c = '';
        for ($i = 0; $i < 12; $i++) $c .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];

        return implode('-', str_split($c, 4));
    }

    private static function clean(string $code): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($code)) ?? '';
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', 'ra-shutdown|'.self::clean($code), (string) config('app.key'));
    }

    private function mail(User $owner, string $subject, string $body): bool
    {
        try {
            Mail::raw($body, fn ($m) => $m->to($owner->email)->subject($subject));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
