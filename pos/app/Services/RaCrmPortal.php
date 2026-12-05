<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Talks to the Soft Access CRM on behalf of a signed-in shop user.
 * Every request carries a fresh, single-use token signed with this installation's secret.
 * Failures never touch checkout or repairs: reads fall back to the last good copy, writes report honestly.
 */
class RaCrmPortal
{
    public function configured(): bool
    {
        $c = config('services.crm');
        return !empty($c['url']) && !empty($c['installation']) && !empty($c['secret']);
    }

    public function token(User $user): string
    {
        $now = time();
        $all = $user->ra_role === 'owner';
        $branchIds = $all ? [] : DB::table('ra_branch_user')->where('user_id', $user->id)->pluck('ra_branch_id')->map(fn ($v) => (int) $v)->all();
        $payload = ['iss' => config('services.crm.installation'), 'aud' => 'soft-access-crm', 'iat' => $now, 'exp' => $now + 120,
            'jti' => (string) Str::uuid(), 'shop_id' => (int) $user->ra_shop_id,
            'user' => ['id' => (int) $user->id, 'name' => $user->name, 'role' => $user->ra_role],
            'all_branches' => $all, 'branch_ids' => $branchIds];
        $body = $this->b64(json_encode($payload));
        return $body . '.' . $this->b64(hash_hmac('sha256', $body, (string) config('services.crm.secret'), true));
    }

    /** @return array{ok:bool, data:mixed, status:int, error:?string, stale:bool, synced_at:?string} */
    public function get(User $user, string $path, array $query = []): array
    {
        $cacheKey = 'crm:' . $user->ra_shop_id . ':' . $user->id . ':' . md5($path . json_encode($query));
        try {
            $res = $this->client($user)->get($this->url($path), $query);
            if ($res->successful()) {
                $out = ['ok' => true, 'data' => $res->json('data'), 'status' => $res->status(), 'error' => null, 'stale' => false, 'synced_at' => now()->toIso8601String()];
                Cache::put($cacheKey, $out, now()->addDay());
                return $out;
            }
            $fail = ['status' => $res->status(), 'error' => $res->json('error.code') ?? 'crm_error'];
        } catch (\Throwable $e) {
            report($e);
            $fail = ['status' => 0, 'error' => 'unreachable'];
        }
        // Access decisions are never served from cache.
        if (in_array($fail['status'], [401, 403, 404], true)) return ['ok' => false, 'data' => null, 'stale' => false, 'synced_at' => null] + $fail;
        $cached = Cache::get($cacheKey);
        if ($cached) return array_merge($cached, ['ok' => true, 'stale' => true, 'error' => $fail['error']]);
        return ['ok' => false, 'data' => null, 'stale' => false, 'synced_at' => null] + $fail;
    }

    /** @return array{ok:bool, data:mixed, status:int, error:?string, fields:array} */
    public function post(User $user, string $path, array $body, ?string $idempotencyKey = null): array
    {
        try {
            $req = $this->client($user);
            if ($idempotencyKey) $req = $req->withHeaders(['Idempotency-Key' => $idempotencyKey]);
            $res = $req->post($this->url($path), $body);
            return ['ok' => $res->successful(), 'data' => $res->json('data'), 'status' => $res->status(),
                'error' => $res->successful() ? null : ($res->json('error.code') ?? ($res->status() === 422 ? 'invalid' : 'crm_error')),
                'fields' => (array) $res->json('errors', [])];
        } catch (\Throwable $e) {
            report($e);
            return ['ok' => false, 'data' => null, 'status' => 0, 'error' => 'unreachable', 'fields' => []];
        }
    }

    private function client(User $user)
    {
        return Http::acceptJson()->asJson()->timeout(config('services.crm.timeout', 6))->connectTimeout(4)
            ->withToken($this->token($user));
    }

    private function url(string $path): string { return rtrim((string) config('services.crm.url'), '/') . '/api/v1/portal/' . ltrim($path, '/'); }

    private function b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
}
