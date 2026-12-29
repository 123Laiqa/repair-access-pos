<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RaTotp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Authenticator enrolment, sign-in challenge, recovery codes and admin reset for lost devices. */
class RaMfaController extends Controller
{
    private function audit(?int $actor, ?int $shop, string $action, array $details = []): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function setup(Request $r)
    {
        $u = $r->user();
        // Changing an existing authenticator needs a fresh check of the current one (handled by passing the challenge first).
        if ($u->hasMfa() && $r->session()->get('ra_mfa_passed') !== $u->id) return redirect()->route('ra.mfa.challenge');
        // Already on: say so, and make a new key only when asked. A second key beside a working entry makes its codes look wrong (26 Dec 2026).
        if ($u->hasMfa() && $r->boolean('change')) $r->session()->put('ra_mfa_changing', $u->id);
        if ($u->hasMfa() && $r->session()->get('ra_mfa_changing') !== $u->id) return response()->view('ra.mfa.already')->header('Cache-Control', 'no-store');
        $secret = $r->session()->get('ra_mfa_setup_secret') ?: RaTotp::newSecret();
        $r->session()->put('ra_mfa_setup_secret', $secret);
        $handover = \App\Services\RaCustomerHandover::row($u);
        $window = ($handover || $u->hasMfa()) ? null : app(\App\Services\RaMfaDeferral::class)->active($u);
        $handoverSkips = $handover ? \App\Services\RaCustomerHandover::remaining($r,$u,$handover) : null;
        return response()->view('ra.mfa.setup', ['uri' => RaTotp::uri($secret, $u->email, 'Repair Access'), 'secret' => trim(chunk_split($secret, 4, ' ')),
            'changing' => $u->hasMfa(), 'codes' => $r->session()->pull('ra_mfa_new_codes'), 'window' => $window, 'handoverSkips' => $handoverSkips, 'handoverDeadline' => $handover->expires_at ?? null])->header('Cache-Control', 'no-store');
    }

    /** "Set up later" during an approved setup window. The deadline never moves. */
    public function later(Request $r)
    {
        $u = $r->user();
        if (\App\Services\RaCustomerHandover::row($u)) {
            if (!app(\App\Services\RaCustomerHandover::class)->skip($r,$u)) return redirect()->route('ra.mfa.setup')->withErrors(['code'=>'Set up your authenticator before continuing.']);
            return redirect()->route('ra.home');
        }
        $window = $u->hasMfa() ? null : app(\App\Services\RaMfaDeferral::class)->active($u);
        if (!$window) return redirect()->route('ra.mfa.setup');
        $r->session()->put('ra_mfa_later', $u->id);
        $this->audit($u->id, $u->ra_shop_id, 'auth.mfa_setup_later', ['expires_at' => (string) $window->expires_at]);
        return redirect()->intended(route('ra.home'));
    }

    public function saveSetup(Request $r)
    {
        $u = $r->user();
        if ($u->hasMfa() && $r->session()->get('ra_mfa_passed') !== $u->id) return redirect()->route('ra.mfa.challenge');
        // A page left open from before it was turned on, or the button pressed twice.
        if ($u->hasMfa() && $r->session()->get('ra_mfa_changing') !== $u->id) return redirect()->route($r->session()->has('ra_mfa_new_codes') ? 'ra.mfa.codes' : 'ra.mfa.setup');
        $d = $r->validate(['code' => 'required|string|max:10', 'password' => 'required|string']);
        $key = 'ra-mfa-setup:' . $u->id;
        if (RateLimiter::tooManyAttempts($key, 5)) return back()->withErrors(['code' => 'Too many attempts. Wait a minute and try again.']);
        if (!Hash::check($d['password'], $u->password)) { RateLimiter::hit($key, 60); return back()->withErrors(['password' => 'Your password is not correct.']); }
        $secret = (string) $r->session()->get('ra_mfa_setup_secret');
        $step = $secret ? RaTotp::verify($secret, $d['code']) : null;
        if ($step === null) {
            RateLimiter::hit($key, 60);
            [$why, $say] = $this->whyNot($u, $secret, $d['code']);
            $this->audit($u->id, $u->ra_shop_id, 'auth.mfa_setup_failed', ['why' => $why]); // the reason only, never the code
            return back()->withErrors(['code' => $say]);
        }
        $codes = collect(range(1, (int) config('ra_identity.recovery_codes', 8)))->map(fn () => strtoupper(Str::random(5) . '-' . Str::random(5)))->all();
        $fields=['mfa_secret' => $secret, 'mfa_enabled_at' => now(), 'mfa_last_step' => $step,
            'mfa_recovery_codes' => array_map(fn ($c) => hash('sha256', $c), $codes)];
        if (\App\Services\RaCustomerHandover::row($u)) {
            DB::transaction(function() use($u,$r,$d,$fields) {
                $fresh=User::whereKey($u->id)->lockForUpdate()->firstOrFail();
                $row=\App\Services\RaCustomerHandover::row($fresh,true);
                abort_unless($row && \App\Services\RaCustomerHandover::validOwner($fresh,$row) && in_array($row->state,['claimed','enrolled'],true)
                    && Hash::check($d['password'],$fresh->password),403);
                if (!$fresh->hasMfa()) abort_unless(\App\Services\RaCustomerHandover::interactive($r,$fresh,$row),403);
                else abort_unless($row->state==='enrolled' && $r->session()->get('ra_mfa_passed')===$fresh->id && $r->session()->get('ra_mfa_changing')===$fresh->id && \App\Services\RaCustomerHandover::verified($r,$fresh),403);
                $fresh->forceFill($fields)->save();
                app(\App\Services\RaCustomerHandover::class)->complete($fresh,$row);
                \Illuminate\Support\Facades\Auth::setUser($fresh);
                $r->session()->put(\App\Services\RaCustomerHandover::VERIFIED,\App\Services\RaMobileStaff::stamp($fresh));
            },3);
        } else $u->forceFill($fields)->save();
        $r->session()->forget(['ra_mfa_setup_secret', 'ra_mfa_changing']);
        // A new authenticator ends trust given under the old one.
        if (\Illuminate\Support\Facades\Schema::hasTable('ra_mfa_trusted_devices')) {
            DB::table('ra_mfa_trusted_devices')->where('user_id', $u->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        }
        $r->session()->put('ra_mfa_passed', $u->id);
        $r->session()->put('ra_mfa_new_codes', $codes); // shown once on the next page
        RateLimiter::clear($key);
        $this->audit($u->id, $u->ra_shop_id, 'auth.mfa_enrolled');
        app(\App\Services\RaMfaDeferral::class)->enrolled($u);
        $r->session()->forget('ra_mfa_later');
        return redirect()->route('ra.mfa.codes');
    }

    /** @return array{string, string} what went wrong for the record, and what to tell the person. Nothing here lets a code in. */
    private function whyNot(User $u, string $secret, string $code): array
    {
        if (!$secret) return ['no_key', 'This page was open too long. Here is a new key: add it to your authenticator app, then type its code.'];
        if ($u->hasMfa() && RaTotp::verify((string) $u->mfa_secret, $code) !== null) return ['current_entry', 'That code is from the entry you already use, and two-step sign-in is already on. To change it, add the new key below first.'];
        for ($min = 1; $min <= 60; $min++) foreach ([-60, 60] as $way) if (RaTotp::verify($secret, $code, now()->getTimestamp() + $min * $way) !== null) {
            return ['clock', "Your phone's clock is about $min ".($min === 1 ? 'minute' : 'minutes').' '.($way < 0 ? 'behind' : 'ahead').'. Set its time to automatic, then try the next code.'];
        }
        return ['other_entry', 'That code did not match this key. If your app has more than one Repair Access entry, use the newest one, or add the key below again.'];
    }

    public function codes(Request $r)
    {
        $codes = $r->session()->pull('ra_mfa_new_codes');
        if (!$codes) return redirect()->route('ra.home');
        return response()->view('ra.mfa.codes', ['codes' => $codes])->header('Cache-Control', 'no-store');
    }

    public function challenge(Request $r)
    {
        $u = $r->user();
        if (!$u->hasMfa()) return redirect()->route('ra.mfa.setup');
        if ($r->session()->get('ra_mfa_passed') === $u->id) return redirect()->route('ra.home');
        return response()->view('ra.mfa.challenge')->header('Cache-Control', 'no-store');
    }

    public function verify(Request $r)
    {
        $u = $r->user();
        $d = $r->validate(['code' => 'required|string|max:20']);
        $key = 'ra-mfa:' . $u->id;
        if (RateLimiter::tooManyAttempts($key, 5) || \App\Services\RaReviewerLogin::waits($u)) return back()->withErrors(['code' => 'Too many attempts. Wait a minute and try again.']);
        $code = strtoupper(trim($d['code']));
        $ok = false; $usedRecovery = false;
        if (\App\Services\RaCustomerHandover::row($u)) {
            [$ok,$usedRecovery,$verifiedStamp] = DB::transaction(function() use($u,$code) {
                $fresh=User::whereKey($u->id)->lockForUpdate()->firstOrFail();
                $row=\App\Services\RaCustomerHandover::row($fresh,true);
                if (!$row || $row->state !== 'enrolled' || !\App\Services\RaCustomerHandover::validOwner($fresh,$row) || !$fresh->hasMfa()) return [false,false,null];
                if (preg_match('/^\d{6}$/',preg_replace('/\s+/','',$code))) {
                    $step=RaTotp::verify((string)$fresh->mfa_secret,$code);
                    if ($step===null || $step <= (int)$fresh->mfa_last_step) return [false,false,null];
                    $fresh->forceFill(['mfa_last_step'=>$step])->save();
                    return [true,false,\App\Services\RaMobileStaff::stamp($fresh)];
                }
                $h=hash('sha256',$code); $hashes=(array)$fresh->mfa_recovery_codes;
                if (!in_array($h,$hashes,true)) return [false,false,null];
                $fresh->forceFill(['mfa_recovery_codes'=>array_values(array_diff($hashes,[$h]))])->save();
                return [true,true,\App\Services\RaMobileStaff::stamp($fresh)];
            },3);
        } elseif (\App\Services\RaReviewerLogin::used($u, $code)) {
            $ok = $usedRecovery = true;
        } elseif (preg_match('/^\d{6}$/', preg_replace('/\s+/', '', $code))) {
            $step = RaTotp::verify((string) $u->mfa_secret, $code);
            if ($step !== null && $step > (int) $u->mfa_last_step) { // a code can be used once
                $u->forceFill(['mfa_last_step' => $step])->save();
                $ok = true;
            }
        } else {
            $hashes = (array) $u->mfa_recovery_codes;
            $h = hash('sha256', $code);
            if (in_array($h, $hashes, true)) {
                $u->forceFill(['mfa_recovery_codes' => array_values(array_diff($hashes, [$h]))])->save();
                $ok = true; $usedRecovery = true;
            }
        }
        if (!$ok) { RateLimiter::hit($key, 60); \App\Services\RaReviewerLogin::wrong($u); $this->audit($u->id, $u->ra_shop_id, 'auth.mfa_failed'); return back()->withErrors(['code' => 'That code did not work.']); }
        RateLimiter::clear($key);
        $r->session()->regenerate();
        if (isset($verifiedStamp)) $r->session()->put(\App\Services\RaCustomerHandover::VERIFIED,$verifiedStamp);
        $r->session()->put('ra_mfa_passed', $u->id);
        $r->session()->forget(\App\Services\RaSignInMemory::SESSION_TRUSTED); // a fresh code clears the "sensitive actions need a code" mark
        if ($r->boolean('trust_device') && !$usedRecovery && !\App\Services\RaCustomerHandover::row($u)) app(\App\Services\RaSignInMemory::class)->trust($r, $u);
        $this->audit($u->id, $u->ra_shop_id, $usedRecovery ? 'auth.mfa_recovery_code_used' : 'auth.mfa_passed', $usedRecovery ? ['remaining' => count((array) $u->mfa_recovery_codes)] : []);
        return redirect()->intended(route('ra.home'));
    }

    /** Lost phone: the shop owner resets a staff member's authenticator; the platform super admin resets an owner's. */
    public function reset(Request $r, int $userId)
    {
        $by = $r->user();
        $target = User::findOrFail($userId);
        $allowed = ($by->ra_role === 'super_admin' && $target->id !== $by->id)
            || ($by->ra_role === 'owner' && $target->ra_shop_id === $by->ra_shop_id && $target->id !== $by->id && $target->ra_role !== 'owner');
        abort_unless($allowed, 403);
        $reset=function(User $actor,User $owner) {
            $owner->forceFill(['mfa_secret'=>null,'mfa_enabled_at'=>null,'mfa_recovery_codes'=>null,'mfa_last_step'=>null])->save();
            // Existing sessions, cookies, trusted devices and durable handover admission are revoked.
            app(\App\Services\RaSignInMemory::class)->forgetEverywhere($owner,'mfa_reset');
            $this->audit($actor->id,$owner->ra_shop_id,'auth.mfa_reset',['user_id'=>$owner->id]);
        };
        if (\App\Services\RaCustomerHandover::row($target)) {
            DB::transaction(function() use($by,$target,$reset) {
                $actor=User::whereKey($by->id)->lockForUpdate()->firstOrFail();
                $owner=User::whereKey($target->id)->lockForUpdate()->firstOrFail();
                $row=\App\Services\RaCustomerHandover::row($owner,true);
                abort_unless($row && $actor->ra_role==='super_admin' && $actor->ra_status==='active' && !$actor->ra_support_grant_id
                    && $actor->id!==$owner->id,403);
                // No interval in which the previous session can re-enroll against a cleared secret.
                $reset($actor,$owner);
            },3);
        } else $reset($by,$target);
        return back()->with('message', $target->name . ' will set up a new authenticator at next sign-in.');
    }
}
