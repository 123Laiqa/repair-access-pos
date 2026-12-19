<?php

namespace App\Http\Controllers;

use App\Services\RaMobileStaff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** 0110 staff mobile app API: sign-in, context switcher, own phone sessions. JSON only, bearer token. */
class RaMobileStaffApiController extends Controller
{
    public function __construct(private RaMobileStaff $mobile) {}

    private function json(array $body, int $status = 200)
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }

    private function auth(Request $r): array
    {
        abort_unless($this->mobile->enabled(), 404);
        [$u, $s] = $this->mobile->authenticate($r->bearerToken());
        if (!$u) return [null, null, $this->json($s[1], $s[0])];
        Auth::setUser($u); // later action endpoints reuse the web POS permission checks
        return [$u, $s, null];
    }

    public function login(Request $r)
    {
        abort_unless($this->mobile->enabled(), 404);
        $d = $r->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:200',
            'device_name' => 'required|string|max:80', 'platform' => 'required|in:ios,android']);
        [$status, $body] = $this->mobile->start($d['email'], $d['password'], $d['device_name'], $d['platform']);
        return $this->json($body, $status);
    }

    public function mfa(Request $r)
    {
        abort_unless($this->mobile->enabled(), 404);
        $d = $r->validate(['challenge_token' => ['required', 'string', 'regex:/^ramfa_[A-Za-z0-9]{48}$/D'], 'code' => 'required|string|max:20']);
        [$status, $body] = $this->mobile->verify($d['challenge_token'], $d['code']);
        return $this->json($body, $status);
    }

    public function context(Request $r)
    {
        [$u, $s, $error] = $this->auth($r);
        return $error ?? $this->json($this->mobile->context($u, $s));
    }

    public function switchBranch(Request $r)
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return $error;
        $d = $r->validate(['branch_id' => 'required|integer|min:1']);
        if (!$this->mobile->switchBranch($u, $s, (int) $d['branch_id'])) return $this->json(['error' => 'branch_not_allowed', 'message' => 'You are not assigned to that branch.'], 403);
        [$u, $s] = $this->mobile->authenticate($r->bearerToken());
        return $this->json($this->mobile->context($u, $s));
    }

    public function sessions(Request $r)
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return $error;
        return $this->json(['current_session_id' => (int) $s->id, 'sessions' => $this->mobile->list($u, false)->map(fn ($x) => [
            'id' => (int) $x->id, 'device' => $x->device_name, 'platform' => $x->platform, 'last_used_at' => $x->last_used_at])->values()]);
    }

    public function revoke(Request $r, int $id)
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return $error;
        $own = $this->mobile->list($u, false)->contains('id', $id);
        abort_unless($own && $this->mobile->revoke($u, $id, 'signed_out_from_app'), 404);
        return $this->json(['revoked' => true]);
    }

    // ---- pilot screens (Q-MOB-1 to Q-MOB-3) ----------------------------------------------

    /** Signed in, with a branch chosen that is still assigned. */
    private function branchScope(Request $r): array
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return [null, null, $error];
        $branch = app(\App\Services\RaMobileStaffPilot::class)->branch($u, $s);
        if (!$branch) return [null, null, $this->json(['error' => 'choose_branch', 'message' => 'Choose a branch first.'], 409)];
        return [$u, $branch, null];
    }

    private function repairsScope(Request $r): array
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return [null, null, $error];
        if (!app(\App\Services\RaMobileStaffPilot::class)->repairsEnabled($u)) return [null, null, $this->json(['error' => 'feature_off', 'message' => 'Repairs are switched off for this shop.'], 403)];
        return [$u, $branch, null];
    }

    public function home(Request $r)
    {
        [$u, $branch, $error] = $this->branchScope($r);
        return $error ?? $this->json(app(\App\Services\RaMobileStaffPilot::class)->home($u, $branch));
    }

    public function repairs(Request $r)
    {
        [$u, $branch, $error] = $this->repairsScope($r);
        if ($error) return $error;
        $d = $r->validate(['q' => 'nullable|string|max:80', 'filter' => 'nullable|in:active,open,ready,all']);
        return $this->json(['repairs' => app(\App\Services\RaMobileStaffPilot::class)->repairs($u, $branch, $d['q'] ?? null, $d['filter'] ?? null)]);
    }

    public function repair(Request $r, int $id)
    {
        [$u, $branch, $error] = $this->repairsScope($r);
        if ($error) return $error;
        $repair = app(\App\Services\RaMobileStaffPilot::class)->repair($u, $branch, $id);
        return $repair ? $this->json($repair) : $this->json(['error' => 'not_found'], 404);
    }

    /** The first write: the same status change, checks and audit as the web POS (RaOperationsController). */
    public function repairStatus(Request $r, int $id)
    {
        [$u, $branch, $error] = $this->repairsScope($r);
        if ($error) return $error;
        $d = $r->validate(['status' => ['required', \Illuminate\Validation\Rule::in(\App\Services\RaMobileStaffPilot::SETTABLE)], 'note' => 'nullable|string|max:2000']);
        $pilot = app(\App\Services\RaMobileStaffPilot::class);
        if (!$pilot->repair($u, $branch, $id)) return $this->json(['error' => 'not_found'], 404);
        $r->setUserResolver(fn () => $u);
        app(RaOperationsController::class)->updateRepairStatus($r, $id);
        \Illuminate\Support\Facades\DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => 'mobile.repair_status',
            'details' => json_encode(['repair_id' => $id, 'to' => $d['status']]), 'created_at' => now(), 'updated_at' => now()]);
        return $this->json($pilot->repair($u, $branch, $id));
    }

    public function stock(Request $r)
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return $error;
        $d = $r->validate(['q' => 'required|string|min:2|max:80']);
        return $this->json(['products' => app(\App\Services\RaMobileStaffPilot::class)->stock($u, $branch, $d['q'])]);
    }

    /** Trade credit lookup (read only): who may buy on account and how much credit is left. */
    public function creditAccounts(Request $r)
    {
        [$u, $branch, $error] = $this->branchScope($r);
        if ($error) return $error;
        $credit = app(\App\Services\RaTradeCredit::class);
        if (!$credit->enabled((int) $u->ra_shop_id)) return $this->json(['error' => 'trade_credit_off'], 404);
        $d = $r->validate(['q' => 'nullable|string|max:80']);
        return $this->json(['accounts' => $credit->lookup((int) $u->ra_shop_id, (string) ($d['q'] ?? ''))]);
    }

    public function logout(Request $r)
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return $error;
        $this->mobile->revoke($u, (int) $s->id, 'signed_out');
        return $this->json(['signed_out' => true]);
    }
}
