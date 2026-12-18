<?php

namespace App\Services\Connections;

use App\Services\RaSms;
use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aircall caller look-up. Aircall posts call events to a secret per-shop address; for an inbound call from a number
 * that matches exactly one of the shop's customers, an Insight Card (name, open repairs, link to the POS) is added to
 * the call in Aircall. Unknown numbers, outbound calls and other events are ignored.
 */
final class RaAircall
{
    public static function available(): bool
    {
        return (bool) config('ra_aircall.enabled') && Schema::hasTable('ra_aircall_connections');
    }

    public static function connection(int $shop): ?object
    {
        return DB::table('ra_aircall_connections')->where('ra_shop_id', $shop)->first();
    }

    private static function http(string $id, string $token)
    {
        return Http::baseUrl(rtrim((string) config('ra_aircall.api'), '/'))->timeout((int) config('ra_aircall.timeout_seconds', 10))->acceptJson()->asJson()->withBasicAuth($id, $token);
    }

    public static function hookUrl(object $c): string
    {
        return route('ra.aircall.hook', Crypt::decryptString($c->hook_token_encrypted));
    }

    /** Check the API ID + token with Aircall (read only), then save. The webhook token from Aircall is optional extra proof. */
    public static function save(int $shop, int $actor, string $apiId, ?string $token, ?string $webhookToken): void
    {
        $old = self::connection($shop);
        $apiId = trim($apiId); $token = trim((string) $token); $webhookToken = trim((string) $webhookToken);
        if (!preg_match('/^[A-Za-z0-9]{8,80}$/', $apiId)) throw ValidationException::withMessages(['api_id' => 'Paste the API ID from Aircall (Integrations & API, API keys).']);
        if ($token === '' && !$old) throw ValidationException::withMessages(['api_token' => 'Paste the API token as well.']);
        if ($token !== '' && !preg_match('/^[A-Za-z0-9]{8,80}$/', $token)) throw ValidationException::withMessages(['api_token' => 'That doesn\'t look like an Aircall API token.']);
        $secret = $token !== '' ? $token : Crypt::decryptString($old->api_token_encrypted);
        try { $r = self::http($apiId, $secret)->get('/ping'); }
        catch (\Throwable) { throw ValidationException::withMessages(['api_token' => 'Couldn\'t reach Aircall. Try again in a minute.']); }
        if (!$r->successful()) throw ValidationException::withMessages(['api_token' => 'Aircall did not accept the API ID and token.']);
        $row = ['api_id' => $apiId, 'api_token_encrypted' => Crypt::encryptString($secret), 'updated_at' => now()]
            + ($webhookToken !== '' ? ['aircall_webhook_token_hash' => hash('sha256', $webhookToken)] : []);
        if (!$old) {
            $hook = Str::random(48);
            $row += ['hook_hash' => hash('sha256', $hook), 'hook_token_encrypted' => Crypt::encryptString($hook), 'active' => false, 'created_by' => $actor, 'created_at' => now()];
        }
        DB::table('ra_aircall_connections')->updateOrInsert(['ra_shop_id' => $shop], $row);
        self::audit($shop, $actor, 'aircall.saved', []);
    }

    public static function setActive(int $shop, int $actor, bool $on): void
    {
        abort_unless(self::connection($shop), 404);
        DB::table('ra_aircall_connections')->where('ra_shop_id', $shop)->update(['active' => $on, 'updated_at' => now()]);
        self::audit($shop, $actor, $on ? 'aircall.started' : 'aircall.paused', []);
    }

    public static function disconnect(int $shop, int $actor): void
    {
        DB::table('ra_aircall_connections')->where('ra_shop_id', $shop)->delete();
        self::audit($shop, $actor, 'aircall.disconnected', []);
    }

    /** The shop's customers whose phone is this number (compared in +44 form). */
    public static function match(int $shop, string $e164): array
    {
        $tail = substr(preg_replace('/\D/', '', $e164), -9);
        if (strlen($tail) < 9) return [];
        $cands = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNotNull('phone')->where('phone', 'like', '%'.substr($tail, -4))
            ->when(Schema::hasColumn('ra_customers', 'merged_into_id'), fn ($q) => $q->whereNull('merged_into_id'))
            ->when(Schema::hasColumn('ra_customers', 'erased_at'), fn ($q) => $q->whereNull('erased_at'))->limit(200)->get(['id', 'name', 'phone']);
        return $cands->filter(fn ($c) => RaSms::e164($c->phone) === $e164)->values()->all();
    }

    /** Handle one webhook. Returns what happened, for the response and tests. */
    public static function handle(string $hookToken, array $payload): string
    {
        if (!self::available() || strlen($hookToken) !== 48) return 'ignored';
        $c = DB::table('ra_aircall_connections')->where('hook_hash', hash('sha256', $hookToken))->first();
        if (!$c || !$c->active || !DB::table('ra_shops')->where('id', $c->ra_shop_id)->where('status', 'approved')->exists()) return 'ignored';
        if ($c->aircall_webhook_token_hash && !hash_equals($c->aircall_webhook_token_hash, hash('sha256', (string) ($payload['token'] ?? '')))) return 'ignored';
        $data = (array) ($payload['data'] ?? []);
        if (($payload['event'] ?? '') !== 'call.created' || ($data['direction'] ?? '') !== 'inbound' || !isset($data['id'])) return 'ignored';
        $e164 = RaSms::e164((string) ($data['raw_digits'] ?? ''));
        if (!$e164) return 'no_number';
        $matches = self::match((int) $c->ra_shop_id, $e164);
        if (count($matches) !== 1) return count($matches) ? 'several' : 'unknown';
        $cust = $matches[0];
        $repairs = DB::table('ra_repairs')->where('ra_shop_id', $c->ra_shop_id)->where('ra_customer_id', $cust->id)->whereNotIn('status', ['collected', 'cancelled'])
            ->orderByDesc('id')->limit(3)->get(['id', 'device_brand', 'device_model', 'status']);
        $contents = [['type' => 'title', 'text' => 'Repair Access', 'link' => route('ra.customers')],
            ['type' => 'shortText', 'label' => 'Customer', 'text' => mb_substr((string) $cust->name, 0, 60)]];
        foreach ($repairs as $r) $contents[] = ['type' => 'shortText', 'label' => 'RA-R'.$r->id, 'text' => mb_substr(trim($r->device_brand.' '.$r->device_model).' · '.str_replace('_', ' ', $r->status), 0, 60)];
        if ($repairs->isEmpty()) $contents[] = ['type' => 'shortText', 'label' => 'Repairs', 'text' => 'No open repairs'];
        try {
            $res = self::http($c->api_id, Crypt::decryptString($c->api_token_encrypted))->post('/calls/'.(int) $data['id'].'/insight_cards', ['contents' => $contents]);
        } catch (\Throwable) { return 'failed'; }
        if (!$res->successful()) return 'failed';
        DB::table('ra_aircall_connections')->where('id', $c->id)->update(['cards_sent' => DB::raw('cards_sent + 1'), 'last_call_at' => now(), 'updated_at' => now()]);
        return 'card_sent';
    }

    private static function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
