<?php

namespace App\Http\Controllers;

use App\Services\RaMobileAdmin;
use Illuminate\Http\Request;

/** Super Admin mobile app pilot: read-only. Every endpoint answers 404 unless RA_MOBILE_ADMIN_API_ENABLED is on. */
class RaMobileAdminApiController extends Controller
{
    public function __construct(private RaMobileAdmin $admin) {}

    private function json(array $body, int $status = 200)
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }

    private function auth(Request $r): array
    {
        abort_unless($this->admin->enabled(), 404);
        [$u, $s] = $this->admin->authenticate($r->bearerToken());
        return $u ? [$u, $s, null] : [null, null, $this->json($s[1], $s[0])];
    }

    public function login(Request $r)
    {
        abort_unless($this->admin->enabled(), 404);
        $d = $r->validate(['email' => 'required|email|max:190', 'password' => 'required|string|max:200', 'device_name' => 'nullable|string|max:80', 'platform' => 'required|in:android,ios,web']);
        [$status, $body] = $this->admin->start($d['email'], $d['password'], (string) ($d['device_name'] ?? 'Phone'), $d['platform']);
        return $this->json($body, $status);
    }

    public function mfa(Request $r)
    {
        abort_unless($this->admin->enabled(), 404);
        $d = $r->validate(['challenge_token' => 'required|string|max:100', 'code' => 'required|string|max:20']);
        [$status, $body] = $this->admin->verify($d['challenge_token'], $d['code']);
        return $this->json($body, $status);
    }

    public function me(Request $r)
    {
        [$u, $s, $deny] = $this->auth($r); if ($deny) return $deny;
        return $this->json(['user' => ['id' => (int) $u->id, 'name' => $u->name, 'email' => $u->email], 'overview' => $this->admin->overview(),
            'session' => ['device' => $s->device_name, 'expires_at' => \Illuminate\Support\Carbon::parse($s->expires_at)->toIso8601String()], 'read_only' => true]);
    }

    public function shops(Request $r)
    {
        [, , $deny] = $this->auth($r); if ($deny) return $deny;
        return $this->json(['shops' => $this->admin->shops(trim((string) $r->query('q', '')), (string) $r->query('status', 'all'))]);
    }

    public function shop(Request $r, int $id)
    {
        [$u, , $deny] = $this->auth($r); if ($deny) return $deny;
        $shop = $this->admin->shop($id);
        if (!$shop) return $this->json(['error' => 'not_found', 'message' => 'Shop not found.'], 404);
        $this->admin->audit($u, 'admin_mobile.shop_viewed', ['shop_id' => $id]);
        return $this->json(['shop' => $shop]);
    }

    public function logout(Request $r)
    {
        [, $s, $deny] = $this->auth($r); if ($deny) return $deny;
        $this->admin->revoke($s);
        return $this->json(['ok' => true]);
    }
}
