<?php

namespace App\Http\Controllers;

use App\Services\Platform\RaWebhooks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, RateLimiter, Schema};

/**
 * The API the Repair Access Zapier app calls (batch 13). A shop owner makes a Zapier API key in POS > Integrations and
 * pastes it into Zapier. Triggers use REST hooks: Zapier adds a webhook for one event when a Zap is switched on and
 * removes it when the Zap is switched off. Actions: add a customer, find a repair.
 */
class RaZapierApiController extends Controller
{
    public const SCOPES = ['zapier' => 'Zapier (customer number only)', 'zapier:full' => 'Zapier, including customer names, phones and emails'];

    public static function available(): bool
    {
        return (bool) config('ra_platform_tools.zapier_enabled') && (bool) config('ra_platform_tools.api_keys_enabled')
            && RaWebhooks::available() && Schema::hasTable('ra_api_clients') && Schema::hasColumn('ra_webhook_endpoints', 'managed_by');
    }

    /** @return object|JsonResponse the API client, or an error response */
    private function client(Request $r)
    {
        if (!self::available()) return $this->error('Not found', 404);
        $ip = 'ra_zapier_ip:' . hash('sha256', (string) $r->ip());
        if (RateLimiter::tooManyAttempts($ip, 120)) return $this->error('Too many requests', 429);
        RateLimiter::hit($ip, 60);
        $bearer = $r->bearerToken();
        if (!is_string($bearer) || !preg_match('/^ra122_[A-Za-z0-9_-]{48}$/D', $bearer)) return $this->error('Unauthorized', 401);
        $c = DB::table('ra_api_clients')->where('token_hash', hash('sha256', $bearer))->whereNull('revoked_at')->first();
        if (!$c || !isset(self::SCOPES[$c->scope])) return $this->error('Unauthorized', 401);
        if (RateLimiter::tooManyAttempts('ra_zapier_client:' . $c->id, 120)) return $this->error('Too many requests', 429);
        RateLimiter::hit('ra_zapier_client:' . $c->id, 60);
        if (!DB::table('ra_shops')->where('id', $c->ra_shop_id)->where('status', 'approved')->exists()) return $this->error('Forbidden', 403);
        DB::table('ra_api_clients')->where('id', $c->id)->update(['last_used_at' => now()]);

        return $c;
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['error' => $message], $status)->header('Cache-Control', 'no-store, private');
    }

    private function ok(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, [], JSON_UNESCAPED_SLASHES)->header('Cache-Control', 'no-store, private');
    }

    private function audit(object $c, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $c->ra_shop_id, 'actor_id' => null, 'action' => $action,
            'details' => json_encode($details + ['api_client' => (int) $c->id]), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Zapier's connection test and label. */
    public function me(Request $r)
    {
        $c = $this->client($r);
        if ($c instanceof JsonResponse) return $c;

        return $this->ok(['shop' => (string) DB::table('ra_shops')->where('id', $c->ra_shop_id)->value('name'), 'customer_details' => $c->scope === 'zapier:full']);
    }

    public function subscribe(Request $r)
    {
        $c = $this->client($r);
        if ($c instanceof JsonResponse) return $c;
        $event = $r->input('event');
        $url = $r->input('target_url');
        if (!is_string($event) || !isset(RaWebhooks::EVENTS[$event])) return $this->error('Unknown event', 422);
        if (!is_string($url) || strlen($url) > 500 || RaWebhooks::urlProblem($url)
            || !in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), config('ra_platform_tools.zapier_hook_hosts', []), true)) {
            return $this->error('target_url must be a Zapier hook address', 422);
        }
        $count = DB::table('ra_webhook_endpoints')->where('ra_shop_id', $c->ra_shop_id)->where('managed_by', 'zapier')->count();
        if ($count >= (int) config('ra_platform_tools.zapier_max_hooks', 50)) return $this->error('Too many Zaps for this shop. Switch some off first.', 422);
        $saved = RaWebhooks::saveEndpoint((int) $c->ra_shop_id, ['url' => $url, 'description' => 'Added by Zapier', 'events' => [$event],
            'include_customer_details' => $c->scope === 'zapier:full'], null);
        DB::table('ra_webhook_endpoints')->where('id', $saved['id'])->update(['managed_by' => 'zapier', 'api_client_id' => $c->id]);
        $this->audit($c, 'zapier.hook_added', ['endpoint' => $saved['id'], 'event' => $event]);

        return $this->ok(['id' => (string) $saved['id']], 201);
    }

    public function unsubscribe(Request $r, int $hook)
    {
        $c = $this->client($r);
        if ($c instanceof JsonResponse) return $c;
        $found = DB::table('ra_webhook_endpoints')->where('id', $hook)->where('ra_shop_id', $c->ra_shop_id)->where('managed_by', 'zapier')->exists();
        if (!$found) return $this->error('Not found', 404);
        DB::transaction(function () use ($hook) {
            DB::table('ra_webhook_deliveries')->where('endpoint_id', $hook)->delete();
            DB::table('ra_webhook_endpoints')->where('id', $hook)->delete();
        });
        $this->audit($c, 'zapier.hook_removed', ['endpoint' => $hook]);

        return $this->ok(['deleted' => true]);
    }

    /** Recent events for Zapier's sample data, shaped like the live hook body. */
    public function samples(Request $r, string $event)
    {
        $c = $this->client($r);
        if ($c instanceof JsonResponse) return $c;
        if (!isset(RaWebhooks::EVENTS[$event])) return $this->error('Unknown event', 422);

        return $this->ok(RaWebhooks::samples((int) $c->ra_shop_id, $event, $c->scope === 'zapier:full'));
    }

    /** Action: add a customer, or return the one that already has this email or phone. */
    public function createCustomer(Request $r)
    {
        $c = $this->client($r);
        if ($c instanceof JsonResponse) return $c;
        $name = trim((string) $r->input('name', ''));
        $email = strtolower(trim((string) $r->input('email', '')));
        $phone = trim((string) $r->input('phone', ''));
        if ($name === '' || mb_strlen($name) > 160) return $this->error('Name is required (up to 160 characters).', 422);
        if ($email !== '' && (mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) return $this->error('Email is not valid.', 422);
        if ($phone !== '' && !preg_match('/^\+?[0-9 ()-]{7,25}$/', $phone)) return $this->error('Phone is not valid.', 422);
        if ($email === '' && $phone === '') return $this->error('Give an email or a phone number.', 422);
        $digits = preg_replace('/\D/', '', $phone);
        $existing = DB::table('ra_customers')->where('ra_shop_id', $c->ra_shop_id)->whereNull('erased_at')->whereNull('merged_into_id')
            ->where(function ($q) use ($email, $digits) {
                if ($email !== '') $q->orWhereRaw('LOWER(email) = ?', [$email]);
                if ($digits !== '') $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '') IN (?, ?)",
                    [$digits, str_starts_with($digits, '44') ? '0' . substr($digits, 2) : $digits]);
            })->orderBy('id')->first();
        if ($existing) return $this->ok(['id' => (int) $existing->id, 'created' => false]);
        $id = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $c->ra_shop_id, 'name' => $name, 'email' => $email ?: null, 'phone' => $phone ?: null,
            'notes' => 'Added by Zapier', 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($c, 'zapier.customer_added', ['customer' => $id]);

        return $this->ok(['id' => $id, 'created' => true], 201);
    }

    /** Search: a repair by its reference (RA-R123) or its tracking reference. */
    public function findRepair(Request $r)
    {
        $c = $this->client($r);
        if ($c instanceof JsonResponse) return $c;
        $ref = trim((string) $r->query('reference', ''));
        if ($ref === '' || strlen($ref) > 120) return $this->error('reference is required', 422);
        $q = DB::table('ra_repairs')->where('ra_shop_id', $c->ra_shop_id);
        $repair = preg_match('/^RA-R(\d{1,12})$/i', $ref, $m) ? $q->where('id', (int) $m[1])->first() : $q->where('slug', $ref)->first();
        if (!$repair) return $this->ok([]);

        return $this->ok([['id' => (int) $repair->id, 'reference' => 'RA-R' . $repair->id, 'tracking_reference' => $repair->slug,
            'status' => $repair->status, 'device' => trim($repair->device_brand . ' ' . $repair->device_model), 'branch_id' => (int) $repair->ra_branch_id,
            'quote_pence' => (int) ($repair->quote_pence ?? 0), 'due_date' => $repair->due_date ?? null, 'customer_id' => $repair->ra_customer_id ? (int) $repair->ra_customer_id : null]]);
    }
}
