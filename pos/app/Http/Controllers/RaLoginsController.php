<?php

namespace App\Http\Controllers;

use App\Services\Logins\Logins;
use App\Services\Logins\Passkey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** The owner's saved website sign-ins. Every answer that carries a locked password needs the person's device check first. */
class RaLoginsController extends Controller
{
    private const LOCKED = ['string', 'max:6000', 'regex:/^[A-Za-z0-9+\/=_-]+$/'];

    private function vault(Request $r, bool $needed = true): ?object
    {
        abort_unless(Logins::for($r->user()), 403);
        $v = Logins::vault($r->user());
        abort_if($needed && !$v, 409, 'Set up Logins first.');

        return $v;
    }

    private function json(array $d = ['ok' => true])
    {
        return response()->json($d)->header('Cache-Control', 'no-store');
    }

    public function index(Request $r)
    {
        $v = $this->vault($r, false);

        return response()->view('ra.logins.index', ['ready' => (bool) $v, 'logins' => $v ? Logins::all($v) : [], 'devices' => $v ? Logins::devices($v) : collect(),
            'host' => Passkey::host($r)])->header('Cache-Control', 'no-store');
    }

    /** A fresh question for the device, and which of the person's devices may answer on this address. */
    public function question(Request $r)
    {
        $v = $this->vault($r, false);

        return $this->json(['challenge' => Passkey::challenge($r), 'devices' => $v ? Logins::devices($v, Passkey::host($r))->map(fn ($d) => ['id' => $d->credential_id, 'mode' => $d->mode, 'salt' => $d->salt])->all() : []]);
    }

    private function newDevice(): array
    {
        return ['name' => 'required|string|max:80', 'mode' => 'required|in:prf,device', 'salt' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'], 'alg' => 'required|integer',
            'recovery_check' => ['required', 'string', 'size:43', 'regex:/^[A-Za-z0-9_-]+$/']]
            + array_fill_keys(['client', 'auth', 'public_key', 'credential_id', 'wrap'], array_merge(['required'], self::LOCKED));
    }

    private function answer(): array
    {
        return array_fill_keys(['client', 'auth', 'signature', 'credential_id'], array_merge(['required'], self::LOCKED));
    }

    public function setUp(Request $r)
    {
        abort_if($this->vault($r, false), 409, 'Logins is already set up. Refresh the page.');
        Logins::setUp($r, $r->validate($this->newDevice() + ['recovery_wrap' => array_merge(['required'], self::LOCKED)]));

        return $this->json();
    }

    /** The person's device said yes: its locked key, and one locked password when they asked to see it. */
    public function open(Request $r)
    {
        $v = $this->vault($r);
        $d = $r->validate($this->answer() + ['uid' => 'nullable|uuid']);
        $device = Logins::checked($r, $v, $d);
        $out = ['wrap' => $device->wrap, 'mode' => $device->mode, 'salt' => $device->salt];
        if ($d['uid'] ?? null) {
            if (Logins::watched($r->user())) throw ValidationException::withMessages(['device' => 'Someone may be able to see your screen. End support or screen sharing first, then view the password.']);
            $row = DB::table('ra_logins')->where('vault_id', $v->id)->where('uid', $d['uid'])->first();
            abort_unless($row && $row->secret, 404);
            $out['secret'] = $row->secret;
            Logins::note($r->user(), 'logins.password_viewed', ['login' => $row->uid]);
        }

        return $this->json($out);
    }

    public function save(Request $r)
    {
        $v = $this->vault($r);
        $d = $r->validate(['uid' => 'required|uuid', 'name' => 'required|string|max:120', 'url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'username' => 'nullable|string|max:190', 'email' => 'nullable|email|max:190', 'secret' => array_merge(['nullable'], self::LOCKED)], ['url.url' => 'Type the website as https://example.com.']);
        Logins::save($r->user(), $v, $d);

        return $this->json();
    }

    public function delete(Request $r, string $uid)
    {
        $n = DB::table('ra_logins')->where('vault_id', $this->vault($r)->id)->where('uid', $uid)->delete();
        abort_unless($n, 404);
        Logins::note($r->user(), 'logins.deleted', ['login' => $uid]);

        return $this->json();
    }

    /** A new or replacement phone: right recovery code, so the browser gets the key locked with that code. */
    public function recover(Request $r)
    {
        $v = $this->vault($r);
        Logins::recovery($r, $v, $r->validate(['recovery_check' => $this->newDevice()['recovery_check']])['recovery_check']);
        Logins::note($r->user(), 'logins.recovery_used');

        return $this->json(['wrap' => $v->recovery_wrap]);
    }

    public function addDevice(Request $r)
    {
        Logins::addDevice($r, $this->vault($r), $r->validate($this->newDevice()));

        return $this->json();
    }

    public function newRecovery(Request $r)
    {
        $v = $this->vault($r);
        $d = $r->validate($this->answer() + ['recovery_check' => $this->newDevice()['recovery_check'], 'recovery_wrap' => array_merge(['required'], self::LOCKED)]);
        Logins::checked($r, $v, $d);
        DB::table('ra_login_vaults')->where('id', $v->id)->update(['recovery_check' => hash('sha256', $d['recovery_check']), 'recovery_wrap' => $d['recovery_wrap'], 'updated_at' => now()]);
        Logins::note($r->user(), 'logins.recovery_changed');
        Logins::tell($r->user(), 'Your Logins recovery code was changed', 'The recovery code for your saved passwords in the POS was changed, and the old one no longer works. If this was not you, contact support.');

        return $this->json();
    }

    public function removeDevice(Request $r, int $id)
    {
        $v = $this->vault($r);
        $this->password($r);
        abort_unless(DB::table('ra_login_devices')->where('vault_id', $v->id)->where('id', $id)->delete(), 404);
        Logins::note($r->user(), 'logins.device_removed');

        return redirect()->route('ra.logins')->with('message', 'Device removed. It can no longer open your passwords.');
    }

    /** No device and no recovery code: nobody can open the passwords any more, so the only way on is an empty start. */
    public function startAgain(Request $r)
    {
        $v = $this->vault($r);
        $r->validate(['sure' => 'accepted'], ['sure.accepted' => 'Tick the box to say you understand.']);
        $this->password($r);
        DB::transaction(function () use ($v) {
            foreach (['ra_logins', 'ra_login_devices'] as $t) DB::table($t)->where('vault_id', $v->id)->delete();
            DB::table('ra_login_vaults')->where('id', $v->id)->delete();
        });
        Logins::note($r->user(), 'logins.started_again');
        Logins::tell($r->user(), 'Your saved Logins were deleted', 'All your saved logins in the POS were deleted from your account so you can start again. If this was not you, contact support.');

        return redirect()->route('ra.logins')->with('message', 'All logins deleted. You can set up again.');
    }

    private function password(Request $r): void
    {
        $r->validate(['password' => 'required|string|max:200']);
        $key = 'ra-logins-password:'.$r->user()->id;
        if (\RateLimiter::tooManyAttempts($key, 5)) throw ValidationException::withMessages(['password' => 'Too many wrong tries. Wait 15 minutes and try again.']);
        if (Hash::check($r->input('password'), (string) $r->user()->password)) return;
        \RateLimiter::hit($key, 900);
        throw ValidationException::withMessages(['password' => 'Password did not match.']);
    }
}
