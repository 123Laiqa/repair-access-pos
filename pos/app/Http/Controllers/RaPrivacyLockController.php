<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RaPrivacyLockGuard;
use App\Services\RaPrivacyLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Owner: POS Admin → Privacy Lock. Super Admin: Privacy locks → verify the owner, then a second person restores. */
class RaPrivacyLockController extends Controller
{
    private function owner(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_role === 'owner' && $u->ra_status === 'active' && !$u->ra_support_grant_id, 403);

        return $u;
    }

    public function show(Request $r, RaPrivacyLock $locks)
    {
        $u = $this->owner($r);
        if (\App\Services\RaShutdown::for($u)) return redirect()->route('ra.shutdown');
        $shop = DB::table('ra_shops')->where('id', $u->ra_shop_id)->first(['id', 'name']);

        return view('ra.privacy-lock.owner', ['shop' => $shop, 'impact' => $locks->impact((int) $shop->id),
            'mfaReady' => $u->hasMfa(),
            'history' => DB::table('ra_shop_locks')->where('ra_shop_id', $shop->id)->orderByDesc('id')->limit(10)->get(['locked_at', 'restored_at', 'website_offline', 'status'])]);
    }

    public function lock(Request $r, RaPrivacyLock $locks)
    {
        $u = $this->owner($r);
        if (\App\Services\RaShutdown::for($u)) return redirect()->route('ra.shutdown');
        $d = $r->validate([
            'confirm_name' => 'required|string|max:190', 'password' => 'required|string|max:200', 'code' => 'required|string|max:20',
            'website_offline' => 'sometimes|boolean', 'reason' => 'nullable|string|max:500', 'understood' => 'accepted',
        ]);
        $name = (string) DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('name');
        if (mb_strtolower(trim($d['confirm_name'])) !== mb_strtolower(trim($name))) {
            throw ValidationException::withMessages(['confirm_name' => 'Type the shop name exactly as shown to confirm.']);
        }
        $key = 'ra-privacy-lock:' . $u->id;
        if (RateLimiter::tooManyAttempts($key, 5)) throw ValidationException::withMessages(['password' => 'Too many attempts. Wait a minute and try again.']);
        try {
            $locks->lock($u, $d['password'], $d['code'], (bool) ($d['website_offline'] ?? false), $d['reason'] ?? null);
        } catch (ValidationException $e) {
            RateLimiter::hit($key, 60);
            throw $e;
        }
        RateLimiter::clear($key);
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return RaPrivacyLockGuard::unavailable($r, 200);
    }

    // ---------- Soft Access (Super Admin) ----------

    public function adminIndex(Request $r, RaPrivacyLock $locks)
    {
        $locks->staff($r->user());
        $rows = DB::table('ra_shop_locks as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')
            ->whereNotNull('l.active_shop_id')->orderBy('l.locked_at')
            ->get(['l.id', 'l.status', 'l.locked_at', 'l.website_offline', 'l.website_mode', 's.name as shop_name', 's.id as shop_id']);
        $recent = DB::table('ra_shop_locks as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')
            ->whereNull('l.active_shop_id')->orderByDesc('l.restored_at')->limit(10)
            ->get(['l.id', 'l.locked_at', 'l.restored_at', 's.name as shop_name']);

        return view('ra.privacy-lock.admin-index', compact('rows', 'recent'));
    }

    public function adminShow(Request $r, RaPrivacyLock $locks, int $id)
    {
        $staff = $locks->staff($r->user());
        $lock = DB::table('ra_shop_locks')->find($id);
        abort_unless($lock, 404);
        $shop = DB::table('ra_shops')->where('id', $lock->ra_shop_id)->first(['id', 'name', 'phone', 'contact_email']);
        $owner = DB::table('users')->where('id', $lock->locked_by)->first(['id', 'name', 'email', 'mfa_enabled_at']);
        $names = DB::table('users')->whereIn('id', array_filter([$lock->verified_by, $lock->restored_by]))->pluck('name', 'id');

        return view('ra.privacy-lock.admin-show', compact('lock', 'shop', 'owner', 'names', 'staff'));
    }

    public function adminEmailCode(Request $r, RaPrivacyLock $locks, int $id)
    {
        $staff = $locks->staff($r->user());
        $locks->sendEmailCode($staff, $id);

        return back()->with('message', 'Restore code emailed to the owner. Ask them to read it to you on your callback.');
    }

    public function adminVerify(Request $r, RaPrivacyLock $locks, int $id)
    {
        $staff = $locks->staff($r->user());
        $d = $r->validate(['callback_confirmed' => 'accepted', 'callback_note' => 'required|string|max:250',
            'method' => 'required|in:mfa,email_code', 'code' => 'required|string|max:20']);
        $locks->verify($staff, $id, $d['method'], $d['code'], $d['callback_note']);

        return back()->with('message', 'Owner verified. A different Soft Access staff member must now approve the restore.');
    }

    public function adminRestore(Request $r, RaPrivacyLock $locks, int $id)
    {
        $staff = $locks->staff($r->user());
        $r->validate(['confirm' => 'accepted']);
        $locks->restore($staff, $id);

        return redirect()->route('ra.admin.privacy_locks')->with('message', 'POS restored. The owner has been emailed.');
    }
}
