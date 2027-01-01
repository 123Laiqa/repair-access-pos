<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaPortalHosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

final class RaCrmSuperAdmin
{
    public const PURPOSE = 'ra-crm-super-admin-handoff-v1';
    public const ISSUE_PATH = '/admin/crm-handover/issue';
    public const ENTER_PATH = '/admin/crm-handover';
    public const MAX_AGE = 180;

    // Specific named, parameter-free GET routes only. Both the name and expected URI must match.
    public const DESTINATIONS = [
        'dashboard' => ['ra.admin', '/admin'],
        'catalogue' => ['ra.master.manage', '/admin/master-catalogue'],
        'sites' => ['ra.admin.frontend', '/admin/frontend-sites'],
        'growth' => ['ra.admin.grow', '/admin/shop-growth'],
        'pages' => ['ra.admin.all-pages', '/admin/all-pages'],
    ];

    public static function origin(mixed $value): bool
    {
        if (!is_string($value) || !preg_match('~^https://([a-z0-9.-]+)$~D', $value, $m)) return false;
        return str_contains($m[1], '.') && filter_var($m[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && !filter_var($m[1], FILTER_VALIDATE_IP) && !str_ends_with($m[1], '.');
    }

    public static function identifier(mixed $id): bool
    {
        return (is_string($id) || is_int($id)) && preg_match('/^[1-9][0-9]{0,14}$/D', (string) $id) === 1;
    }

    public static function configured(): bool
    {
        $c = config('ra_crm_super_admin');
        return ($c['enabled'] ?? false) === true
            && self::origin($c['crm_origin'] ?? null) && self::origin($c['operator_origin'] ?? null)
            && $c['crm_origin'] !== $c['operator_origin']
            && self::identifier($c['crm_owner_id'] ?? null) && self::identifier($c['pos_owner_id'] ?? null)
            && is_string($c['pos_owner_email_sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $c['pos_owner_email_sha256']) === 1
            && is_string($c['secret'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $c['secret']) === 1
            && !hash_equals((string) config('services.crm.secret'), $c['secret'])
            && RaPortalHosts::enabled() && $c['operator_origin'] === 'https://'.RaPortalHosts::host(RaPortalHosts::OPERATOR);
    }

    public static function onOperator(Request $r): void
    {
        abort_unless(self::configured() && $r->getSchemeAndHttpHost() === config('ra_crm_super_admin.operator_origin'), 404);
        abort_unless(!$r->query() && $r->attributes->get(RaPortalHosts::REQUEST_KEY) === RaPortalHosts::OPERATOR, 404);
    }

    public static function owner(?User $u): bool
    {
        return $u && (string) $u->id === (string) config('ra_crm_super_admin.pos_owner_id')
            && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && $u->ra_shop_id === null
            && $u->ra_support_grant_id === null && !$u->trashed()
            && hash_equals((string) config('ra_crm_super_admin.pos_owner_email_sha256'), hash('sha256', strtolower(trim((string) $u->email))));
    }

    public static function destination(mixed $key): ?string
    {
        if (!is_string($key) || !isset(self::DESTINATIONS[$key])) return null;
        [$name, $path] = self::DESTINATIONS[$key];
        $route = Route::getRoutes()->getByName($name);
        return $route && in_array('GET', $route->methods(), true) && $route->uri() === ltrim($path, '/') && !$route->parameterNames() && in_array('auth', $route->gatherMiddleware(), true)
            ? $path : null;
    }

    private static function binding(): string
    {
        return hash_hmac('sha256', json_encode([self::PURPOSE, config('ra_crm_super_admin.crm_origin'),
            config('ra_crm_super_admin.operator_origin'), (string) config('ra_crm_super_admin.crm_owner_id'),
            (string) config('ra_crm_super_admin.pos_owner_id'), (string) config('ra_crm_super_admin.pos_owner_email_sha256')], JSON_THROW_ON_ERROR), config('ra_crm_super_admin.secret'));
    }

    public function issue(Request $r): array
    {
        self::onOperator($r);
        $raw = $r->getContent();
        $sig = (string) $r->header('X-RA-Owner-Handoff-Signature');
        abort_unless($r->isJson() && strlen($raw) <= 1500 && preg_match('/^[a-f0-9]{64}$/D', $sig)
            && hash_equals(hash_hmac('sha256', self::PURPOSE."\nPOST\n".self::ISSUE_PATH."\n".hash('sha256', $raw), config('ra_crm_super_admin.secret')), $sig), 401);
        $p = json_decode($raw, true);
        $keys = ['audience', 'purpose', 'issuer', 'crm_owner_id', 'pos_owner_id', 'role', 'tenant', 'destination', 'timestamp', 'nonce'];
        abort_unless(is_array($p) && count($p) === count($keys) && !array_diff($keys, array_keys($p))
            && $p['purpose'] === self::PURPOSE && $p['audience'] === config('ra_crm_super_admin.operator_origin')
            && $p['issuer'] === config('ra_crm_super_admin.crm_origin')
            && self::identifier($p['crm_owner_id']) && (string) $p['crm_owner_id'] === (string) config('ra_crm_super_admin.crm_owner_id')
            && self::identifier($p['pos_owner_id']) && (string) $p['pos_owner_id'] === (string) config('ra_crm_super_admin.pos_owner_id')
            && $p['role'] === 'owner' && $p['tenant'] === null
            && is_int($p['timestamp']) && abs(now()->timestamp - $p['timestamp']) <= 30
            && is_string($p['nonce']) && preg_match('/^[a-f0-9]{64}$/D', $p['nonce']), 403);
        $path = self::destination($p['destination']);
        abort_unless($path && self::owner(User::find($p['pos_owner_id'])), 403);
        $token = bin2hex(random_bytes(32));
        $exp = now()->timestamp + self::MAX_AGE;
        // Unique nonce rejects repeat requests atomically even under concurrency; keep it after use until expired.
        $ok = DB::table('ra_crm_super_admin_handoffs')->insertOrIgnore([
            'nonce' => $p['nonce'], 'token_hash' => hash('sha256', $token), 'binding' => self::binding(),
            'crm_owner_id' => $p['crm_owner_id'], 'pos_owner_id' => $p['pos_owner_id'], 'destination' => $p['destination'],
            'target_path' => $path, 'expires_at' => $exp, 'created_at' => now(), 'updated_at' => now(),
        ]);
        abort_unless($ok === 1, 409);
        return ['code' => $token, 'expires_at' => $exp];
    }

    public static function authenticatedOwner(Request $r): void
    {
        self::onOperator($r);
        abort_unless(self::owner($r->user()?->fresh()), 403);
        $u = $r->user()->fresh();
        // No grants, role elevation, trusted-device substitute, staged MFA exemption or session creation.
        // The native MFA middleware also runs. Require an enrolled authenticator and its native session marker.
        abort_unless($u->mfaRequired() && $u->hasMfa() && $r->session()->get('ra_mfa_passed') === $u->id
            && $r->session()->get(RaSignInMemory::SESSION_TRUSTED) !== $u->id, 403, 'Sign in with your authenticator before continuing.');
    }

    public function consume(Request $r): string
    {
        self::authenticatedOwner($r);
        $code = $r->input('code');
        abort_unless(is_string($code) && preg_match('/^[a-f0-9]{64}$/D', $code), 403);
        return DB::transaction(function () use ($r, $code) {
            $g = DB::table('ra_crm_super_admin_handoffs')->where('token_hash', hash('sha256', $code))->lockForUpdate()->first();
            abort_unless($g && $g->consumed_at === null && $g->expires_at > now()->timestamp && hash_equals($g->binding, self::binding())
                && (string) $g->crm_owner_id === (string) config('ra_crm_super_admin.crm_owner_id')
                && (string) $g->pos_owner_id === (string) $r->user()->id
                && self::destination($g->destination) === $g->target_path, 403);
            abort_unless(DB::table('ra_crm_super_admin_handoffs')->where('id', $g->id)->whereNull('consumed_at')
                ->where('expires_at', '>', now()->timestamp)->update(['consumed_at' => now()->timestamp, 'updated_at' => now()]) === 1, 409);
            DB::table('ra_audit_logs')->insert(['actor_id' => $r->user()->id, 'ra_shop_id' => null,
                'action' => 'auth.crm_super_admin_handoff', 'details' => json_encode(['destination' => $g->destination]),
                'created_at' => now(), 'updated_at' => now()]);
            return config('ra_crm_super_admin.operator_origin').$g->target_path;
        });
    }
}
