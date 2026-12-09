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

    public function logout(Request $r)
    {
        [$u, $s, $error] = $this->auth($r);
        if ($error) return $error;
        $this->mobile->revoke($u, (int) $s->id, 'signed_out');
        return $this->json(['signed_out' => true]);
    }
}
