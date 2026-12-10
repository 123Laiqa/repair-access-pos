<?php

namespace App\Http\Controllers;

use App\Services\RaSignInMemory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** 0815: the signed-in user's trusted devices, and "Sign out everywhere". */
class RaSignInDevicesController extends Controller
{
    public function index(Request $r, RaSignInMemory $m)
    {
        $u = $r->user();
        return view('ra.account.devices', ['devices' => $m->devices($u), 'trustOn' => RaSignInMemory::trustEnabled($u),
            'rememberOn' => RaSignInMemory::rememberEnabled(), 'trustDays' => (int) config('ra_identity.mfa_trust_days', 30),
            'rememberDays' => (int) config('ra_identity.remember_days', 30)]);
    }

    public function revoke(Request $r, RaSignInMemory $m, int $id)
    {
        $u = $r->user();
        abort_unless($m->revokeDevice($u, $id), 404);
        $m->audit($u, 'auth.mfa_device_revoked', ['device_id' => $id]);
        return back()->with('message', 'That device will ask for your code next time.');
    }

    public function everywhere(Request $r, RaSignInMemory $m)
    {
        $u = $r->user();
        $d = $r->validate(['password' => 'required|string']);
        $key = 'ra-signout-all:'.$u->id;
        if (RateLimiter::tooManyAttempts($key, 5)) return back()->withErrors(['password' => 'Too many attempts. Wait a minute and try again.']);
        if (!Hash::check($d['password'], $u->password)) { RateLimiter::hit($key, 60); return back()->withErrors(['password' => 'Your password is not correct.']); }
        RateLimiter::clear($key);
        $m->forgetEverywhere($u, 'user_request');
        $m->forgetThisDevice($r, null);
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect()->route('ra.login')->with('message', 'You are signed out on every device. Sign in again to continue.');
    }
}
