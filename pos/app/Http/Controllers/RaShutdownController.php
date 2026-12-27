<?php

namespace App\Http\Controllers;

use App\Services\RaPrivacyLock;
use App\Services\RaShutdown;
use App\Support\RaDedicatedStorefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The owner's Shut down page, the public Reopen page and support's passcode box. */
class RaShutdownController extends Controller
{
    public function __construct(private RaShutdown $shutdown) {}

    private function owner(Request $r): object
    {
        $u = $r->user();
        abort_unless(RaShutdown::for($u), 403);

        return $u;
    }

    public function show(Request $r)
    {
        // People arrive here from the public website, so say why instead of a bare "not allowed".
        if (!RaShutdown::for($r->user())) {
            $u = $r->user();

            return response()->view('ra.shutdown.not_here', ['owner' => $u->ra_role === 'owner' && !$u->ra_support_grant_id], 403)->header('Cache-Control', 'no-store');
        }
        $u = $this->owner($r);
        $shop = (int) $u->ra_shop_id;

        return response()->view('ra.shutdown.show', [
            'shop' => DB::table('ra_shops')->where('id', $shop)->first(['id', 'name']), 'impact' => $this->shutdown->impact($shop),
            'saved' => RaShutdown::settings($shop), 'trades' => RaShutdown::trades($shop), 'mfa' => $u->hasMfa(),
            'passcode' => $r->session()->pull('ra_shutdown_passcode'),
            'history' => DB::table('ra_shop_locks')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(10)->get(),
        ])->header('Cache-Control', 'no-store');
    }

    public function shut(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate($this->choices($u) + [
            'confirm_name' => 'required|string|max:190', 'password' => 'required|string|max:200', 'code' => [$u->hasMfa() ? 'required' : 'nullable', 'string', 'max:40'],
            'reason' => 'nullable|string|max:500', 'understood' => 'accepted',
        ], ['understood.accepted' => 'Tick the box to say you understand.']);
        $name = (string) DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('name');
        if (mb_strtolower(trim($d['confirm_name'])) !== mb_strtolower(trim($name))) {
            throw ValidationException::withMessages(['confirm_name' => 'Type the shop name exactly as shown to confirm.']);
        }
        $this->limited('ra-shutdown:'.$u->id, 5, 'password', fn () => $this->shutdown->checkOwner($u, $d['password'], $d['code'] ?? null));
        $this->shutdown->shut($u, $d['website_mode'], $d['trade_mode'] ?? 'receive', $d['reason'] ?? null);
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return response()->view('ra.shutdown.done')->header('Cache-Control', 'no-store');
    }

    public function settings(Request $r)
    {
        $u = $this->owner($r);
        $this->shutdown->saveSettings($u, $r->validate($this->choices($u) + ['skip_choice' => 'sometimes|boolean']));

        return redirect()->route('ra.shutdown')->with('message', 'Shutdown preferences saved.');
    }

    public function passcode(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate(['password' => 'required|string|max:200', 'code' => [$u->hasMfa() ? 'required' : 'nullable', 'string', 'max:40']]);
        $this->limited('ra-shutdown:'.$u->id, 5, 'password', fn () => $this->shutdown->checkOwner($u, $d['password'], $d['code'] ?? null));
        $r->session()->put('ra_shutdown_passcode', $this->shutdown->newPasscode($u));

        return redirect()->to(route('ra.shutdown').'#passcode');
    }

    // ---------- Public: close or reopen ----------

    /** The way in from our public website. Close goes through the normal sign-in to the Shut down page. */
    public function choose()
    {
        abort_unless(RaShutdown::anywhere(), 404);

        return response()->view('ra.shutdown.choose')->header('Cache-Control', 'no-store');
    }

    public function reopenForm()
    {
        abort_unless(RaShutdown::anywhere(), 404);

        return response()->view('ra.shutdown.reopen')->header('Cache-Control', 'no-store');
    }

    public function reopen(Request $r)
    {
        abort_unless(RaShutdown::anywhere(), 404);
        // On a shop's own address only that shop can be reopened.
        $shop = RaDedicatedStorefront::brandedStaff($r) ? RaDedicatedStorefront::shopId($r) : null;
        $key = 'ra-reopen:'.$r->ip();
        if ($r->input('way') === 'passcode') {
            $d = $r->validate(['passcode' => 'required|string|max:40']);
            $this->limited($key, 8, 'passcode', function () use ($d, $shop) {
                if (!$this->shutdown->reopenByPasscode($d['passcode'], $shop)) throw ValidationException::withMessages(['passcode' => 'That backup code did not work. Check it and try again.']);
            });
        } else {
            $d = $r->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:200', 'code' => 'nullable|string|max:40']);
            $this->limited('ra-reopen-as:'.mb_strtolower($d['email']), 8, 'email', fn () => $this->limited($key, 8, 'email',
                fn () => $this->shutdown->reopenByLogin($d['email'], $d['password'], $d['code'] ?? null, $shop)));
        }

        return redirect()->route('login')->with('message', 'Your POS is open again. Sign in to carry on.');
    }

    /** Support: the passcode the owner reads out is enough on its own. */
    public function support(Request $r, RaPrivacyLock $locks)
    {
        $staff = $locks->staff($r->user());
        $d = $r->validate(['passcode' => 'required|string|max:40']);
        $lock = null;
        $this->limited('ra-reopen-support:'.$staff->id, 8, 'passcode', function () use ($d, $staff, &$lock) {
            $lock = $this->shutdown->reopenByPasscode($d['passcode'], null, $staff);
            if (!$lock) throw ValidationException::withMessages(['passcode' => 'That backup code does not match a shop that is shut down.']);
        });

        return redirect()->route('ra.admin.privacy_locks')->with('message', DB::table('ra_shops')->where('id', $lock->ra_shop_id)->value('name').' is open again. The owner has been emailed.');
    }

    // ---------- helpers ----------

    private function choices(object $u): array
    {
        return ['website_mode' => ['required', Rule::in(array_keys(RaShutdown::WEBSITE))]]
            + (RaShutdown::trades((int) $u->ra_shop_id) ? ['trade_mode' => ['required', Rule::in(array_keys(RaShutdown::TRADE))]] : []);
    }

    /** Wrong tries are counted for 15 minutes; a right one clears the count. */
    private function limited(string $key, int $max, string $field, callable $do): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) throw ValidationException::withMessages([$field => 'Too many wrong tries. Wait 15 minutes and try again.']);
        try {
            $do();
        } catch (ValidationException $e) {
            RateLimiter::hit($key, 900);
            throw $e;
        }
        RateLimiter::clear($key);
    }
}
