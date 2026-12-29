<?php
namespace App\Services;

use App\Models\User;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Persistent, account-specific customer security handover. Never toggles billing or global MFA. */
final class RaCustomerHandover
{
    public const LIMIT = 3;
    public const KEY = 'ra_customer_handover_login';
    public const VERIFIED = 'ra_customer_handover_verified';
    public const TABLE = 'ra_customer_handovers';
    public static function installed(): bool { return Schema::hasTable(self::TABLE); }
    public static function enabled(): bool { return config('ra_customer_handover.enabled', false) && self::installed(); }
    public static function row(?User $u, bool $lock = false): ?object
    {
        if (!$u || !$u->id || !self::installed()) return null;
        $q = DB::table(self::TABLE)->where('user_id', $u->id);
        return ($lock ? $q->lockForUpdate() : $q)->first();
    }
    public static function validOwner(User $u, object $row): bool
    {
        return $u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->ra_support_grant_id && !$u->trashed()
            && (int) $u->ra_shop_id === (int) $row->ra_shop_id;
    }
    /** Revocation survives file/Redis sessions too, without affecting ordinary accounts. */
    public static function invalidateVerifiedSessions(User $u): void
    {
        if (self::installed()) DB::table(self::TABLE)->where('user_id',$u->id)->increment('auth_epoch',1,['login_hash'=>null,'admitted_hash'=>null,'updated_at'=>now()]);
    }
    public static function verified(Request $r, User $u): bool
    {
        $stamp=$r->session()->get(self::VERIFIED);
        return is_string($stamp) && hash_equals(RaMobileStaff::stamp($u),$stamp);
    }
    public static function nativeAllowed(User $u): bool
    {
        $row = self::row($u);
        return !$row || (self::validOwner($u, $row) && $row->state === 'enrolled' && $u->hasMfa());
    }
    public static function recoveryAllowed(User $u): bool
    {
        $row = self::row($u);
        return !$row || ($row->state === 'enrolled' && $u->hasMfa());
    }
    public static function eligible(User $u): bool
    {
        if ((class_exists(RaReviewerLogin::class) && RaReviewerLogin::is($u)) || !self::enabled() || !in_array($u->ra_shop_id.':'.$u->id, config('ra_customer_handover.owners', []), true)
            || !self::validOwner($u, (object)['ra_shop_id' => $u->ra_shop_id]) || $u->hasMfa() || $u->mfa_enabled_at
            || !empty($u->mfa_recovery_codes) || !RaShop::whereKey($u->ra_shop_id)->where('status', 'approved')->exists()) return false;
        if (User::where('ra_shop_id',$u->ra_shop_id)->where('ra_role','owner')->where('ra_status','active')->count() !== 1) return false;
        if (DB::table('ra_audit_logs')->where(function($q) use($u) {
            $q->where(fn($w) => $w->where('actor_id',$u->id)->where('action','auth.mfa_enrolled'))
              ->orWhere(fn($w) => $w->where('action','auth.mfa_reset')->where('details',json_encode(['user_id'=>$u->id])));
        })->exists()) return false;
        if (Schema::hasTable('ra_mfa_deferrals') && DB::table('ra_mfa_deferrals')->where('user_id',$u->id)->where('end_reason','enrolled')->exists()) return false;
        // Do not hand over an identity with another operator-controlled sign-in address, even unverified.
        if (Schema::hasTable('ra_login_emails') && DB::table('ra_login_emails')->where('user_id',$u->id)->exists()) return false;
        // Previously provisioned offline PINs cannot be remotely taken from an offline till. Refuse these accounts.
        if (Schema::hasTable('ra_till_pins') && DB::table('ra_till_pins')->where('user_id',$u->id)->exists()) return false;
        if (DB::table('ra_audit_logs')->where('actor_id',$u->id)->whereIn('action',['till_pin.set','till_pin.changed'])->exists()) return false;
        if (Schema::hasTable('ra_devices') && DB::table('ra_devices')->where('ra_shop_id',$u->ra_shop_id)->where('offline_until','>',now())->exists()) return false;
        return !self::row($u);
    }
    private static function audit(User $u, int $actor, string $event, array $details = []): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id'=>$actor,'ra_shop_id'=>$u->ra_shop_id,'action'=>'auth.customer_handover_'.$event,
            'details'=>json_encode(['user_id'=>$u->id]+$details),'created_at'=>now(),'updated_at'=>now()]);
    }
    private static function update(object $row, array $values): void
    {
        DB::table(self::TABLE)->where('id',$row->id)->update($values+['updated_at'=>now()]);
    }
    public function arm(User $operator, int $ownerId, int $shop, string $email): string
    {
        abort_unless(!(class_exists(RaReviewerLogin::class) && RaReviewerLogin::is($operator)) && $operator->ra_role === 'super_admin' && $operator->hasMfa() && $operator->ra_status === 'active',403);
        return DB::transaction(function() use($operator,$ownerId,$shop,$email){
            $actor=User::whereKey($operator->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->ra_role==='super_admin' && $actor->ra_status==='active' && !$actor->ra_support_grant_id && $actor->hasMfa(),403);
            $u = User::whereKey($ownerId)->lockForUpdate()->firstOrFail();
            abort_unless((int)$u->ra_shop_id === $shop && strcasecmp($u->email,$email) === 0 && self::eligible($u),422,'This is not an eligible prepared account.');
            $temporary = Str::random(36);
            DB::table(self::TABLE)->insert(['user_id'=>$u->id,'ra_shop_id'=>$shop,'armed_by'=>$operator->id,'state'=>'armed',
                'skips_used'=>0,'expires_at'=>now()->addDays(7),'created_at'=>now(),'updated_at'=>now()]);
            $u->forceFill(['password'=>Hash::make($temporary)])->save();
            if (Schema::hasTable('ra_password_resets')) DB::table('ra_password_resets')->where('user_id',$u->id)->delete();
            app(RaSignInMemory::class)->forgetEverywhere($u,'customer_handover');
            self::audit($u,$operator->id,'armed');
            return $temporary;
        },3);
    }
    public function cancel(User $operator, int $ownerId, int $shop): void
    {
        abort_unless(!(class_exists(RaReviewerLogin::class) && RaReviewerLogin::is($operator)) && $operator->ra_role === 'super_admin' && $operator->hasMfa() && $operator->ra_status === 'active',403);
        DB::transaction(function() use($operator,$ownerId,$shop){
            $actor=User::whereKey($operator->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->ra_role==='super_admin' && $actor->ra_status==='active' && !$actor->ra_support_grant_id && $actor->hasMfa(),403);
            $u = User::whereKey($ownerId)->lockForUpdate()->firstOrFail();
            $row = self::row($u,true);
            abort_unless($row && self::validOwner($u,$row) && $row->state === 'armed' && !$row->claimed_at && (int)$row->ra_shop_id === $shop,422);
            self::update($row,['state'=>'cancelled','login_hash'=>null,'admitted_hash'=>null]);
            $u->forceFill(['password'=>Hash::make(Str::random(64))])->save();
            app(RaSignInMemory::class)->forgetEverywhere($u,'customer_handover_cancelled');
            self::audit($u,$operator->id,'cancelled');
        },3);
    }
    /** Only invoke after an actual password authentication, never from middleware, remember cookies, or app tokens. */
    public function login(Request $r, User $u, string $password): bool
    {
        if (!self::row($u)) return true;
        return DB::transaction(function() use($r,$u,$password){
            $fresh = User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $row = self::row($fresh,true);
            if (!$row || !self::validOwner($fresh,$row) || $row->state === 'cancelled' || !Hash::check($password,$fresh->password)
                || ($row->state === 'armed' && now()->gte(Carbon::parse($row->expires_at)))) return false;
            $nonce = Str::random(64);
            self::update($row,['login_hash'=>hash('sha256',$nonce),'admitted_hash'=>null]);
            $r->session()->put(self::KEY, ['nonce'=>$nonce,'password_hash'=>hash('sha256',$fresh->password)]);
            return true;
        },3);
    }
    public static function interactive(Request $r, User $u, object $row): bool
    {
        $login = $r->session()->get(self::KEY);
        return is_array($login) && !empty($login['nonce']) && !empty($row->login_hash)
            && hash_equals($row->login_hash,hash('sha256',$login['nonce']))
            && hash_equals(hash('sha256',$u->password), (string) ($login['password_hash'] ?? ''));
    }
    public function password(Request $r, User $u, string $password): void
    {
        DB::transaction(function() use($r,$u,$password){
            $fresh = User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $row = self::row($fresh,true);
            abort_unless($row && $row->state === 'armed' && self::validOwner($fresh,$row) && self::interactive($r,$fresh,$row)
                && now()->lt(Carbon::parse($row->expires_at)),403);
            if (Hash::check($password,$fresh->password)) throw ValidationException::withMessages(['password'=>'Choose a new password, not the temporary password.']);
            $fresh->forceFill(['password'=>Hash::make($password)])->save();
            self::update($row,['state'=>'claimed','claimed_at'=>now()]);
            app(RaSignInMemory::class)->forgetEverywhere($fresh,'customer_handover_claimed');
            if (Schema::hasTable('ra_password_resets')) DB::table('ra_password_resets')->where('user_id',$fresh->id)->delete();
            self::audit($fresh,$fresh->id,'password_changed');
            // forgetEverywhere revoked the old temporary-password nonce. Only the successful claimant
            // receives a new nonce bound to the new password; this remains one logical login.
            $nonce=Str::random(64);
            self::update($row,['login_hash'=>hash('sha256',$nonce),'admitted_hash'=>null]);
            $r->session()->regenerate(true);
            $r->session()->put(self::KEY,['nonce'=>$nonce,'password_hash'=>hash('sha256',$fresh->password)]);
            \Illuminate\Support\Facades\Auth::setUser($fresh);
            $r->session()->forget(['ra_mfa_passed','ra_mfa_later','ra_mfa_setup_secret',self::VERIFIED,RaSignInMemory::SESSION_TRUSTED]);
        },3);
    }
    private static function grace(object $row): bool
    {
        return $row->state === 'claimed' && now()->lt(Carbon::parse($row->expires_at));
    }
    public static function remaining(Request $r, User $u, object $row): int
    {
        if (!self::validOwner($u,$row) || $u->hasMfa() || !self::interactive($r,$u,$row) || !self::grace($row)) return 0;
        return max(0,self::LIMIT-(int)$row->skips_used);
    }
    public static function admitted(Request $r, User $u, object $row): bool
    {
        return self::interactive($r,$u,$row) && self::grace($row) && (int)$row->skips_used <= self::LIMIT
            && !empty($row->admitted_hash) && hash_equals($row->login_hash,$row->admitted_hash);
    }
    public function skip(Request $r, User $u): bool
    {
        return DB::transaction(function() use($r,$u){
            $fresh=User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $row=self::row($fresh,true);
            if (!$row || !self::validOwner($fresh,$row) || $fresh->hasMfa()) return false;
            if (self::admitted($r,$fresh,$row)) return true; // same logical login, duplicate POST does not increment
            if (!self::remaining($r,$fresh,$row)) return false;
            self::update($row,['skips_used'=>(int)$row->skips_used+1,'admitted_hash'=>$row->login_hash]);
            self::audit($fresh,$fresh->id,'mfa_skipped',['skips_used'=>(int)$row->skips_used+1]);
            return true;
        },3);
    }
    /** Called inside the same identity row lock/transaction as MFA secret persistence. */
    public function complete(User $u, object $row): void
    {
        if ($row->state === 'claimed') {
            self::update($row,['state'=>'enrolled','completed_at'=>now(),'admitted_hash'=>null]);
            if (Schema::hasTable('ra_password_resets')) DB::table('ra_password_resets')->where('user_id',$u->id)->delete();
            self::audit($u,$u->id,'mfa_enrolled');
        }
    }
    /** Deliberately allow only the everyday POS routes, including their normal form/AJAX submissions. */
    public static function ordinaryRoute(?string $name): bool
    {
        return in_array($name, ['ra.home','ra.pos','ra.customers','ra.customers.create','ra.customers.update',
            'ra.products','ra.inventory','ra.checkout','ra.checkout.complete','ra.sales.show',
            'ra.repairs','ra.repairs.create','ra.repairs.show','ra.repairs.status','ra.repairs.technician',
            'ra.fast_repair','ra.fast_repair.create','ra.repair_services.search','ra.pos_repair_requests.create','ra.pos_repair_requests.store'],true);
    }
}
