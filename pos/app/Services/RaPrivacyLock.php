<?php

namespace App\Services;

use App\Http\Controllers\RaSupportAccessController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Owner-only Privacy Lock.
 *
 * Locking: the shop owner, after password + authenticator check, closes the shop's POS for everyone in it.
 * Every staff session is ended, support grants are revoked, and from then on any request by a member of the
 * shop gets a neutral "POS unavailable" page. Nothing is deleted. The public website stays up unless the owner
 * ticked "also take the website offline" (Q-LCK-2).
 *
 * Restoring (Q-LCK-1): never from the locked POS. A Soft Access staff member (Super Admin) calls the owner back
 * on the number on file and checks the owner's authenticator code or a one-time code emailed to the owner's
 * address on file. A second, different Soft Access staff member then approves the restore.
 */
class RaPrivacyLock
{
    /** @var array<int, object|false> per-request cache */
    private static array $cache = [];

    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function active(int $shop): ?object
    {
        if ($shop <= 0) return null;
        if (!array_key_exists($shop, self::$cache)) {
            self::$cache[$shop] = Schema::hasTable('ra_shop_locks')
                ? (DB::table('ra_shop_locks')->where('active_shop_id', $shop)->first() ?: false)
                : false;
        }

        return self::$cache[$shop] ?: null;
    }

    public static function websiteOffline(int $shop): bool
    {
        return (bool) (self::active($shop)?->website_offline);
    }

    /** Shutdown choice 1: the website stays up but takes no new bookings, orders, sell requests, quotes or payments. */
    public static function websitePaused(int $shop): bool
    {
        return (self::active($shop)?->website_mode ?? null) === 'pause';
    }

    /** Shops shut down right now. Scheduled sends and AI work leave these alone until they reopen. @return array<int, int> */
    public static function lockedShops(): array
    {
        // Every timed job skips these shops, so a test copy is one of them.
        return array_merge(\App\Support\TestCopy::ids(), Schema::hasTable('ra_shop_locks')
            ? DB::table('ra_shop_locks')->whereNotNull('active_shop_id')->pluck('active_shop_id')->map(fn ($id) => (int) $id)->all() : []);
    }

    /** What the owner sees before confirming. Counts only; no names or customer data. */
    public function impact(int $shop): array
    {
        $users = DB::table('users')->where('ra_shop_id', $shop)->pluck('id');
        $sessions = Schema::hasTable('sessions')
            ? DB::table('sessions')->whereIn('user_id', $users)->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime', 120))->getTimestamp())->count()
            : 0;
        $grants = DB::table('ra_support_access_grants')->where('ra_shop_id', $shop)->whereIn('status', ['approved', 'pending'])->get()
            ->filter(fn ($g) => in_array(RaSupportAccessController::effectiveStatus($g), ['approved', 'pending'], true))->count();
        $repairs = Schema::hasTable('ra_repairs')
            ? DB::table('ra_repairs')->where('ra_shop_id', $shop)->whereNotIn('status', ['collected', 'completed', 'cancelled'])->count() : 0;
        $transfers = Schema::hasTable('ra_stock_requests')
            ? DB::table('ra_stock_requests')->where('ra_shop_id', $shop)->where('state', 'in_transit')->count() : 0;

        return [
            'staff_accounts' => DB::table('users')->where('ra_shop_id', $shop)->where('ra_status', 'active')->count(),
            'sessions' => $sessions,
            'support_grants' => $grants,
            'open_repairs' => $repairs,
            'stock_in_transit' => $transfers,
            'desktop_tills' => Schema::hasTable('ra_devices') ? DB::table('ra_devices')->where('ra_shop_id', $shop)->where('status', 'active')->count() : 0,
            'offline_window_hours' => Schema::hasTable('ra_device_settings')
                ? app(RaDesktopDevices::class)->offlineHours($shop) : (int) config('ra_privacy_lock.offline_window_hours', 12),
        ];
    }

    public function lock(User $owner, string $password, string $code, bool $websiteOffline, ?string $reason): object
    {
        abort_unless($owner->ra_shop_id && $owner->ra_role === 'owner' && $owner->ra_status === 'active' && !$owner->ra_support_grant_id, 403);
        $shop = (int) $owner->ra_shop_id;
        if (!Hash::check($password, (string) $owner->password)) {
            $this->audit($shop, $owner->id, 'privacy_lock.reauth_failed', ['step' => 'password']);
            throw ValidationException::withMessages(['password' => 'Password or code did not match.']);
        }
        if (!$this->checkTotp($owner, $code)) {
            $this->audit($shop, $owner->id, 'privacy_lock.reauth_failed', ['step' => 'code']);
            throw ValidationException::withMessages(['password' => 'Password or code did not match.']);
        }

        $lock = $this->close($owner, $websiteOffline, $reason);
        $this->notifyOwners($shop, 'Your Repair Access POS is locked',
            "Your shop's POS was locked at " . now()->format('j M Y H:i') . " by the owner account.\n\n"
            . "Everyone in the shop has been signed out. Nothing has been deleted."
            . ($lock->website_offline ? " Your public website is offline." : " Your public website is still online.")
            . "\n\nTo restore access, contact Soft Access support. We will call you back on the phone number on file before anything is restored.");

        return $lock;
    }

    /** Puts the lock in force and signs everyone in the shop out. The caller has already checked the owner. */
    public function close(User $owner, bool $websiteOffline, ?string $reason, array $extra = []): object
    {
        $shop = (int) $owner->ra_shop_id;
        $lock = DB::transaction(function () use ($owner, $shop, $websiteOffline, $reason, $extra) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $existing = DB::table('ra_shop_locks')->where('active_shop_id', $shop)->first();
            if ($existing) return $existing;

            $users = DB::table('users')->where('ra_shop_id', $shop)->pluck('id');
            $sessions = Schema::hasTable('sessions') ? DB::table('sessions')->whereIn('user_id', $users)->delete() : 0;
            $grants = DB::table('ra_support_access_grants')->where('ra_shop_id', $shop)->whereIn('status', ['approved', 'pending'])
                ->update(['status' => 'revoked', 'revoked_by' => $owner->id, 'revoked_at' => now(), 'updated_at' => now()]);
            app(RaLiveSupport::class)->endAllFor($shop, null, 'privacy_lock');
            $id = DB::table('ra_shop_locks')->insertGetId([
                'ra_shop_id' => $shop, 'active_shop_id' => $shop, 'status' => 'locked', 'website_offline' => $websiteOffline,
                'reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null,
                'locked_by' => $owner->id, 'locked_at' => now(), 'sessions_ended' => $sessions, 'grants_revoked' => $grants,
                'created_at' => now(), 'updated_at' => now(),
            ] + $extra);
            $this->audit($shop, $owner->id, 'privacy_lock.locked', ['lock_id' => $id, 'website_offline' => $websiteOffline, 'sessions_ended' => $sessions, 'grants_revoked' => $grants]);

            return DB::table('ra_shop_locks')->find($id);
        });
        self::flush();
        Computers\ScreenHelp::endAll('shut_down', $owner, $shop);

        return $lock;
    }

    // ---------- Soft Access side ----------

    public function staff(?User $u): User
    {
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);

        return $u;
    }

    public function sendEmailCode(User $staff, int $lockId): void
    {
        $lock = $this->open($lockId, ['locked']);
        $code = (string) random_int(100000, 999999);
        DB::table('ra_shop_locks')->where('id', $lock->id)->update([
            'email_code_hash' => hash('sha256', $lock->id . '|' . $code), 'email_code_expires_at' => now()->addMinutes(15),
            'email_code_attempts' => 0, 'updated_at' => now(),
        ]);
        $this->notifyOwners((int) $lock->ra_shop_id, 'Your Repair Access restore code',
            "Your restore code is {$code}. Read it to Soft Access support only on the call they made to you. It expires in 15 minutes.\n\nIf you did not ask to restore your POS, do not share this code.", true);
        $this->audit((int) $lock->ra_shop_id, $staff->id, 'privacy_lock.email_code_sent', ['lock_id' => $lock->id]);
    }

    /** Step 1: callback to the number on file confirmed, plus the owner's authenticator code or the emailed code. */
    public function verify(User $staff, int $lockId, string $method, string $code, string $note): object
    {
        // Failed attempts are recorded outside the transaction so a rejected code still counts.
        $result = DB::transaction(function () use ($staff, $lockId, $method, $code, $note) {
            $lock = $this->open($lockId, ['locked'], true);
            $code = preg_replace('/\s+/', '', $code) ?? '';
            $ok = false;
            if ($method === 'mfa') {
                $owner = User::where('id', $lock->locked_by)->first();
                $ok = $owner && $this->checkTotp($owner, $code);
            } elseif ($method === 'email_code') {
                if (!$lock->email_code_hash || !$lock->email_code_expires_at || now()->greaterThan($lock->email_code_expires_at)) {
                    throw ValidationException::withMessages(['code' => 'Send a new email code first; the last one has expired or none was sent.']);
                }
                if ((int) $lock->email_code_attempts >= 5) throw ValidationException::withMessages(['code' => 'Too many attempts. Send a new email code.']);
                $ok = hash_equals((string) $lock->email_code_hash, hash('sha256', $lock->id . '|' . $code));
            }
            if (!$ok) return [false, $lock];
            DB::table('ra_shop_locks')->where('id', $lock->id)->update([
                'status' => 'verified', 'verified_by' => $staff->id, 'verified_at' => now(), 'verification_method' => $method,
                'callback_note' => mb_substr(trim($note), 0, 250), 'email_code_hash' => null, 'email_code_expires_at' => null, 'updated_at' => now(),
            ]);
            $this->audit((int) $lock->ra_shop_id, $staff->id, 'privacy_lock.owner_verified', ['lock_id' => $lock->id, 'method' => $method]);

            return [true, DB::table('ra_shop_locks')->find($lock->id)];
        });
        [$ok, $lock] = $result;
        if (!$ok) {
            if ($method === 'email_code') DB::table('ra_shop_locks')->where('id', $lock->id)->increment('email_code_attempts');
            $this->audit((int) $lock->ra_shop_id, $staff->id, 'privacy_lock.verification_failed', ['lock_id' => $lock->id, 'method' => $method]);
            throw ValidationException::withMessages(['code' => 'That code did not match.']);
        }

        return $lock;
    }

    /** Step 2: a different Soft Access staff member lifts the lock. */
    public function restore(User $staff, int $lockId): object
    {
        $lock = DB::transaction(function () use ($staff, $lockId) {
            $lock = $this->open($lockId, ['verified'], true);
            if ((int) $lock->verified_by === (int) $staff->id) {
                throw ValidationException::withMessages(['restore' => 'A second Soft Access staff member must approve the restore.']);
            }
            DB::table('ra_shop_locks')->where('id', $lock->id)->update([
                'status' => 'restored', 'active_shop_id' => null, 'restored_by' => $staff->id, 'restored_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit((int) $lock->ra_shop_id, $staff->id, 'privacy_lock.restored', ['lock_id' => $lock->id, 'verified_by' => (int) $lock->verified_by]);

            return DB::table('ra_shop_locks')->find($lock->id);
        });
        self::flush();
        $this->notifyOwners((int) $lock->ra_shop_id, 'Your Repair Access POS has been restored',
            "Soft Access support restored your shop's POS at " . now()->format('j M Y H:i') . " after calling you back and checking your code.\n\n"
            . "Staff can sign in again. Support access that was open before the lock stays ended; approve a new request if you need help.\n\nIf you did not ask for this, contact Soft Access support at once.");

        return $lock;
    }

    // ---------- helpers ----------

    private function open(int $lockId, array $states, bool $forUpdate = false): object
    {
        $q = DB::table('ra_shop_locks')->where('id', $lockId);
        if ($forUpdate) $q->lockForUpdate();
        $lock = $q->first();
        abort_unless($lock && $lock->active_shop_id !== null, 404);
        if (!in_array($lock->status, $states, true)) {
            throw ValidationException::withMessages(['restore' => $lock->status === 'verified' ? 'The owner is already verified; a second staff member can now approve.' : 'Verify the owner first.']);
        }

        return $lock;
    }

    public function checkTotp(User $u, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (!$u->hasMfa() || !preg_match('/^\d{6}$/', $code)) return false;
        $step = RaTotp::verify((string) $u->mfa_secret, $code);
        if ($step === null || $step <= (int) $u->mfa_last_step) return false; // each code once
        $u->forceFill(['mfa_last_step' => $step])->save();

        return true;
    }

    /** The shop's contact email and its active owner accounts, never other staff. */
    public function notifyOwners(int $shop, string $subject, string $body, bool $ownersOnly = false): void
    {
        $to = DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->pluck('email')->all();
        if (!$ownersOnly) $to[] = DB::table('ra_shops')->where('id', $shop)->value('contact_email');
        foreach (array_unique(array_filter(array_map('strtolower', $to))) as $addr) {
            try { Mail::raw($body, fn ($m) => $m->to($addr)->subject($subject)); } catch (\Throwable $e) { report($e); }
        }
    }

    public function audit(int $shop, ?int $actor, string $action, array $details = []): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
