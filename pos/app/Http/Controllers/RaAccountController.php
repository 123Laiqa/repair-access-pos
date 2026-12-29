<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Sign-in addresses and password reset. The business address stays primary; an extra verified personal address can also
 * be used to sign in and to reset the password. Both share the same account, permissions and authenticator.
 */
class RaAccountController extends Controller
{
    private function audit(?int $actor, ?int $shop, string $action, array $details = []): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Resolves a sign-in address (primary or verified extra) to its user. */
    public static function userFor(string $email): ?User
    {
        $email = strtolower(trim($email));
        $u = User::whereRaw('lower(email) = ?', [$email])->first();
        if ($u) return $u;
        $id = DB::table('ra_login_emails')->where('email', $email)->whereNotNull('verified_at')->value('user_id');
        return $id ? User::find($id) : null;
    }

    private function notifyAll(User $u, string $subject, string $body): void
    {
        $to = array_merge([$u->email], DB::table('ra_login_emails')->where('user_id', $u->id)->whereNotNull('verified_at')->pluck('email')->all());
        foreach (array_unique($to) as $addr) {
            try { Mail::raw($body, fn ($m) => $m->to($addr)->subject($subject)); } catch (\Throwable $e) { report($e); }
        }
    }

    public function emails(Request $r)
    {
        $u = $r->user();
        abort_if($u->ra_support_grant_id, 403);
        return view('ra.account.emails', ['user' => $u, 'extra' => DB::table('ra_login_emails')->where('user_id', $u->id)->get()]);
    }

    public function addEmail(Request $r)
    {
        $u = $r->user();
        abort_if($u->ra_support_grant_id, 403);
        $d = $r->validate(['email' => 'required|email|max:190', 'password' => 'required|string']);
        if (!Hash::check($d['password'], $u->password)) return back()->withErrors(['password' => 'Your password is not correct.']); // recent authentication
        $email = strtolower(trim($d['email']));
        $taken = User::whereRaw('lower(email) = ?', [$email])->exists() || DB::table('ra_login_emails')->where('email', $email)->exists();
        if ($taken) return back()->withErrors(['email' => 'That address is already used for sign-in.']); // every address resolves to one account
        if (DB::table('ra_login_emails')->where('user_id', $u->id)->count() >= 1) return back()->withErrors(['email' => 'You can add one extra address. Remove the current one first.']);
        $token = Str::random(48);
        DB::table('ra_login_emails')->insert(['user_id' => $u->id, 'email' => $email, 'verify_token_hash' => hash('sha256', $token), 'verify_expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
        try {
            Mail::raw("Confirm {$email} as an extra sign-in address for your Repair Access account:\n\n" . route('ra.account.emails.verify', ['token' => $token]) . "\n\nThis link expires in 24 hours. If you did not ask for this, ignore this email.",
                fn ($m) => $m->to($email)->subject('Confirm your extra sign-in address'));
        } catch (\Throwable $e) { report($e); }
        $this->audit($u->id, $u->ra_shop_id, 'account.login_email_added', ['email' => $email]);
        $this->notifyAll($u, 'A sign-in address was added', "Someone signed in as you added {$email} as an extra sign-in address. If this was not you, change your password and tell your shop owner.");
        return back()->with('message', 'Check ' . $email . ' for a confirmation link.');
    }

    public function verifyEmail(Request $r, string $token)
    {
        $row = DB::table('ra_login_emails')->where('verify_token_hash', hash('sha256', $token))->first();
        abort_unless($row && $row->verify_expires_at && now()->lt($row->verify_expires_at), 404);
        DB::table('ra_login_emails')->where('id', $row->id)->update(['verified_at' => now(), 'verify_token_hash' => null, 'verify_expires_at' => null, 'updated_at' => now()]);
        $u = User::find($row->user_id);
        $this->audit($row->user_id, $u?->ra_shop_id, 'account.login_email_verified', ['email' => $row->email]);
        return redirect()->route('ra.login')->with('message', 'Address confirmed. You can now sign in with it.');
    }

    public function removeEmail(Request $r, int $id)
    {
        $u = $r->user();
        $d = $r->validate(['password' => 'required|string']);
        if (!Hash::check($d['password'], $u->password)) return back()->withErrors(['password' => 'Your password is not correct.']);
        $row = DB::table('ra_login_emails')->where('id', $id)->where('user_id', $u->id)->first();
        abort_unless($row, 404);
        DB::table('ra_login_emails')->where('id', $row->id)->delete();
        $this->audit($u->id, $u->ra_shop_id, 'account.login_email_removed', ['email' => $row->email]);
        $this->notifyAll($u, 'A sign-in address was removed', "{$row->email} can no longer be used to sign in to your Repair Access account.");
        try { Mail::raw("{$row->email} was removed from a Repair Access account.", fn ($m) => $m->to($row->email)->subject('Sign-in address removed')); } catch (\Throwable) {}
        return back()->with('message', 'Address removed.');
    }

    // ---------- password reset (generic responses, single-use expiring links) ----------

    public function forgotForm() { return view('ra.account.forgot'); }

    public function sendReset(Request $r)
    {
        $d = $r->validate(['email' => 'required|email|max:190']);
        $key = 'ra-reset:' . $r->ip();
        if (!RateLimiter::tooManyAttempts($key, 5)) {
            RateLimiter::hit($key, 600);
            $u = self::userFor($d['email']);
            $token=$u ? DB::transaction(function() use($u,$d) {
                $fresh=User::whereKey($u->id)->lockForUpdate()->first();
                if (!$fresh || $fresh->ra_status!=='active' || $fresh->ra_support_grant_id || $fresh->trashed() || !\App\Services\RaCustomerHandover::recoveryAllowed($fresh)) return null;
                $token=Str::random(48);
                DB::table('ra_password_resets')->where('user_id',$fresh->id)->whereNull('used_at')->delete();
                DB::table('ra_password_resets')->insert(['user_id'=>$fresh->id,'token_hash'=>hash('sha256',$token),'sent_to'=>strtolower($d['email']),
                    'expires_at'=>now()->addMinutes(60),'created_at'=>now(),'updated_at'=>now()]);
                return $token;
            },3) : null;
            if ($token) {
                try {
                    Mail::raw("Reset your Repair Access password:\n\n" . route('ra.password.reset', ['token' => $token]) . "\n\nThe link works once and expires in 60 minutes. You will still need your authenticator code to sign in.",
                        fn ($m) => $m->to(strtolower($d['email']))->subject('Reset your Repair Access password'));
                } catch (\Throwable $e) { report($e); }
                $this->audit($u->id, $u->ra_shop_id, 'account.password_reset_requested', ['sent_to' => strtolower($d['email'])]);
            }
        }
        // Same answer whether or not the address exists.
        return back()->with('message', 'If that address belongs to an account, we have sent a reset link.');
    }

    public function resetForm(string $token)
    {
        $row = DB::table('ra_password_resets')->where('token_hash', hash('sha256', $token))->whereNull('used_at')->where('expires_at', '>', now())->first();
        abort_unless($row, 404);
        return view('ra.account.reset', ['token' => $token]);
    }

    public function reset(Request $r)
    {
        $d = $r->validate(['token' => 'required|string', 'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()]]);
        $row = DB::transaction(function () use ($d) {
            $candidate=DB::table('ra_password_resets')->where('token_hash',hash('sha256',$d['token']))->whereNull('used_at')->where('expires_at','>',now())->first();
            abort_unless($candidate,404);
            $u=User::whereKey($candidate->user_id)->lockForUpdate()->firstOrFail();
            abort_unless(\App\Services\RaCustomerHandover::recoveryAllowed($u),403);
            $row=DB::table('ra_password_resets')->where('id',$candidate->id)->where('token_hash',hash('sha256',$d['token']))->whereNull('used_at')->where('expires_at','>',now())->lockForUpdate()->first();
            abort_unless($row,404);
            DB::table('ra_password_resets')->where('id', $row->id)->update(['used_at' => now(), 'updated_at' => now()]);
            $u->forceFill(['password' => Hash::make($d['password'])])->save(); // MFA settings are untouched
            return [$row,$u];
        },3);
        [$row,$u] = $row;
        // Ends every session, "Keep me signed in" cookie and trusted device.
        app(\App\Services\RaSignInMemory::class)->forgetEverywhere($u, 'password_reset');
        $this->audit($u->id, $u->ra_shop_id, 'account.password_reset', ['via' => $row->sent_to]);
        $this->notifyAll($u, 'Your password was changed', 'Your Repair Access password was reset. If this was not you, contact your shop owner straight away.');
        return redirect()->route('ra.login')->with('message', 'Password changed. Sign in with your new password.');
    }
}
