<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

final class CrmSuperAdminHandoff
{
    public const PURPOSE = 'ra-crm-super-admin-handoff-v1';
    public const ISSUE_PATH = '/admin/crm-handover/issue';
    public const ENTER_PATH = '/admin/crm-handover';
    public const DESTINATIONS = [
        'dashboard' => 'Shops and dashboard',
        'catalogue' => 'Master catalogue',
        'sites' => 'Frontend sites',
        'growth' => 'Shop growth',
        'pages' => 'All Super Admin pages',
    ];

    private static function origin(mixed $value): bool
    {
        if (!is_string($value) || !preg_match('~^https://([a-z0-9.-]+)$~D', $value, $m)) return false;
        return str_contains($m[1], '.') && filter_var($m[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && !filter_var($m[1], FILTER_VALIDATE_IP) && !str_ends_with($m[1], '.');
    }

    private static function identifier(mixed $id): bool
    {
        return (is_string($id) || is_int($id)) && preg_match('/^[1-9][0-9]{0,14}$/D', (string) $id) === 1;
    }

    public static function allowed(Request $r): bool
    {
        $c = config('ra_crm_super_admin');
        if (($c['enabled'] ?? false) !== true || !self::origin($c['crm_origin'] ?? null)
            || !self::origin($c['operator_origin'] ?? null) || $c['crm_origin'] === $c['operator_origin']
            || $r->getSchemeAndHttpHost() !== $c['crm_origin']
            || !self::identifier($c['crm_owner_id'] ?? null) || !self::identifier($c['pos_owner_id'] ?? null)
            || !is_string($c['crm_owner_email_sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $c['crm_owner_email_sha256'])
            || !is_string($c['secret'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $c['secret'])) return false;
        // Actual CRM code is not in this repository: fail closed unless the stand-in's explicit owner and active status contract holds.
        $u = $r->user()?->fresh();
        return $u && (string) $u->getAuthIdentifier() === (string) $c['crm_owner_id'] && $u->status === 'active'
            && hash_equals($c['crm_owner_email_sha256'], hash('sha256', strtolower(trim((string) $u->email))))
            && method_exists($u, 'roles') && in_array('owner', (array) $u->roles(), true)
            && $u->getAttribute('tenant_id') === null && $u->getAttribute('client_id') === null && $u->getAttribute('ra_shop_id') === null
            && $u->getAttribute('deleted_at') === null && $u->getAttribute('ra_support_grant_id') === null;
    }

    public function issue(Request $r): array
    {
        abort_unless(self::allowed($r) && !$r->query(), 403);
        $key = $r->input('destination');
        abort_unless(is_string($key) && isset(self::DESTINATIONS[$key]), 422);
        $c = config('ra_crm_super_admin');
        $body = json_encode([
            'purpose' => self::PURPOSE, 'audience' => $c['operator_origin'], 'issuer' => $c['crm_origin'],
            'crm_owner_id' => (string) $c['crm_owner_id'], 'pos_owner_id' => (string) $c['pos_owner_id'],
            'role' => 'owner', 'tenant' => null, 'destination' => $key, 'timestamp' => now()->timestamp,
            'nonce' => bin2hex(random_bytes(32)),
        ], JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha256', self::PURPOSE."\nPOST\n".self::ISSUE_PATH."\n".hash('sha256', $body), $c['secret']);
        try {
            $response = Http::withOptions(['allow_redirects' => false, 'verify' => true])->connectTimeout(4)->timeout(8)
                ->acceptJson()->withHeaders(['X-RA-Owner-Handoff-Signature' => $sig])
                ->withBody($body, 'application/json')->post($c['operator_origin'].self::ISSUE_PATH);
            $data = $response->json();
        } catch (\Throwable) {
            // Do not include provider errors, request signatures or codes in logs, flash or errors.
            abort(503, 'Super Admin handover is unavailable. Try again.');
        }
        abort_unless($response->status() === 201 && is_array($data) && is_string($data['code'] ?? null)
            && preg_match('/^[a-f0-9]{64}$/D', $data['code']) && is_int($data['expires_at'] ?? null)
            && $data['expires_at'] > now()->timestamp && $data['expires_at'] <= now()->timestamp + 180, 503, 'Super Admin handover is unavailable. Try again.');
        return ['code' => $data['code'], 'expires_at' => $data['expires_at'], 'page' => self::DESTINATIONS[$key],
            'operator' => $c['operator_origin'].self::ENTER_PATH];
    }
}
