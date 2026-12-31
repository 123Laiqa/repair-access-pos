<?php

namespace App\Services\Logins;

use App\Services\AgentPro\EvaVoice;
use App\Services\RaPrivacyLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * The owner's saved website sign-ins. Website, username and email are readable (Eva may read them out);
 * passwords arrive locked and leave locked. A locked password is handed out only after the person used
 * their fingerprint, face or screen lock, and only their own browser can open it.
 */
class Logins
{
    public static function for(?object $u): bool
    {
        return $u && $u->ra_shop_id && $u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->ra_support_grant_id
            && EvaVoice::named((string) config('ra_logins.shops'), (int) $u->ra_shop_id) && Schema::hasTable('ra_logins');
    }

    public static function vault(object $u): ?object
    {
        return DB::table('ra_login_vaults')->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->first();
    }

    /** @return array<int, array<string, mixed>> never a password, locked or not */
    public static function all(object $vault): array
    {
        return DB::table('ra_logins')->where('vault_id', $vault->id)->get()
            ->map(fn ($l) => ['uid' => $l->uid, 'has' => $l->secret !== null] + json_decode(Crypt::decryptString($l->details), true))
            ->sortBy(fn ($l) => mb_strtolower($l['name']))->values()->all();
    }

    public static function devices(object $vault, ?string $host = null)
    {
        return DB::table('ra_login_devices')->where('vault_id', $vault->id)->when($host, fn ($q) => $q->where('host', $host))->orderBy('id')->get();
    }

    public static function setUp(Request $r, array $d): void
    {
        $u = $r->user();
        Passkey::made($r, $d['client'], $d['auth'], $d['public_key'], (int) $d['alg']);
        DB::transaction(function () use ($r, $u, $d) {
            DB::table('users')->where('id', $u->id)->lockForUpdate()->first();
            if (self::vault($u)) throw ValidationException::withMessages(['device' => 'Logins is already set up. Refresh the page.']);
            $id = DB::table('ra_login_vaults')->insertGetId(['user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'recovery_check' => hash('sha256', $d['recovery_check']),
                'recovery_wrap' => $d['recovery_wrap'], 'created_at' => now(), 'updated_at' => now()]);
            self::keepDevice($r, $id, $d);
        });
        self::note($u, 'logins.set_up');
    }

    public static function addDevice(Request $r, object $vault, array $d): void
    {
        self::recovery($r, $vault, $d['recovery_check']);
        Passkey::made($r, $d['client'], $d['auth'], $d['public_key'], (int) $d['alg']);
        if (self::devices($vault)->count() >= (int) config('ra_logins.devices')) throw ValidationException::withMessages(['device' => 'Remove a device you no longer use first.']);
        self::keepDevice($r, (int) $vault->id, $d);
        self::note($r->user(), 'logins.device_added');
        self::tell($r->user(), 'A device was added to your Logins', 'A device called "'.$d['name'].'" can now open your saved passwords in the POS. If this was not you, open Logins, remove it, make a new recovery code and change your POS password.');
    }

    private static function keepDevice(Request $r, int $vault, array $d): void
    {
        $hash = hash('sha256', Passkey::dec($d['credential_id']));
        if (DB::table('ra_login_devices')->where('credential_hash', $hash)->exists()) throw ValidationException::withMessages(['device' => 'This device is already added.']);
        DB::table('ra_login_devices')->insert(['vault_id' => $vault, 'name' => $d['name'], 'host' => Passkey::host($r), 'credential_hash' => $hash, 'credential_id' => $d['credential_id'],
            'public_key' => $d['public_key'], 'alg' => (int) $d['alg'], 'mode' => $d['mode'], 'salt' => $d['salt'], 'wrap' => $d['wrap'], 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The person used their fingerprint, face or screen lock just now, on a device that belongs to this store. */
    public static function checked(Request $r, object $vault, array $d): object
    {
        $device = DB::table('ra_login_devices')->where('vault_id', $vault->id)->where('host', Passkey::host($r))->where('credential_hash', hash('sha256', Passkey::dec($d['credential_id'])))->first();
        if (!$device) throw ValidationException::withMessages(['device' => 'This device is not added to your Logins yet.']);
        $count = Passkey::used($r, $device, $d['client'], $d['auth'], $d['signature']);
        DB::table('ra_login_devices')->where('id', $device->id)->update(['sign_count' => $count, 'last_used_at' => now(), 'updated_at' => now()]);

        return $device;
    }

    /** The recovery code itself never reaches us, only a value made from it. */
    public static function recovery(Request $r, object $vault, string $check): void
    {
        $key = 'ra-logins-recovery:'.$vault->id;
        if (\RateLimiter::tooManyAttempts($key, 6)) throw ValidationException::withMessages(['recovery' => 'Too many wrong tries. Wait 15 minutes and try again.']);
        if (hash_equals($vault->recovery_check, hash('sha256', $check))) return;
        \RateLimiter::hit($key, 900);
        self::note($r->user(), 'logins.recovery_failed');
        throw ValidationException::withMessages(['recovery' => 'That recovery code did not work. Check it and try again.']);
    }

    public static function save(object $u, object $vault, array $d): void
    {
        $details = Crypt::encryptString(json_encode(['name' => $d['name'], 'url' => (string) ($d['url'] ?? ''), 'username' => (string) ($d['username'] ?? ''), 'email' => (string) ($d['email'] ?? '')]));
        $row = DB::table('ra_logins')->where('uid', $d['uid'])->first();
        abort_if($row && (int) $row->vault_id !== (int) $vault->id, 404);
        if ($row) {
            DB::table('ra_logins')->where('id', $row->id)->update(['details' => $details, 'updated_at' => now()] + (isset($d['secret']) ? ['secret' => $d['secret']] : []));
        } else {
            if (DB::table('ra_logins')->where('vault_id', $vault->id)->count() >= (int) config('ra_logins.max')) throw ValidationException::withMessages(['name' => 'You have reached the most logins we keep.']);
            DB::table('ra_logins')->insert(['vault_id' => $vault->id, 'uid' => $d['uid'], 'details' => $details, 'secret' => $d['secret'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        }
        self::note($u, $row ? 'logins.changed' : 'logins.added', ['login' => $d['uid']]);
    }

    /** Nobody else may be looking at the screen while a password is on it. */
    public static function watched(object $u): bool
    {
        foreach ([['ra_live_support_sessions', 'user_id', ['waiting', 'live']], ['ra_browser_assist_sessions', 'ra_shop_id', ['waiting', 'paired']]] as [$table, $col, $on]) {
            if (Schema::hasTable($table) && DB::table($table)->where($col, $col === 'user_id' ? $u->id : $u->ra_shop_id)->whereIn('status', $on)->where('created_at', '>', now()->subDay())->exists()) return true;
        }

        return \App\Services\Computers\ScreenHelp::watched((int) $u->ra_shop_id);
    }

    /** Which login, never its name or address. */
    public static function note(object $u, string $what, array $more = []): void
    {
        app(RaPrivacyLock::class)->audit((int) $u->ra_shop_id, (int) $u->id, $what, $more);
    }

    public static function tell(object $u, string $subject, string $body): void
    {
        try { \Mail::raw($body, fn ($m) => $m->to($u->email)->subject($subject)); } catch (\Throwable $e) { report($e); }
    }
}
