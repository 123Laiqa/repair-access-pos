<?php

namespace App\Services\Connections;

use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Sends newsletter subscribers to a list in the shop's own Klaviyo account with their recorded consent, and brings
 * Klaviyo unsubscribes back. Nobody is re-subscribed: anyone Klaviyo shows as unsubscribed is unsubscribed here too
 * and is never sent again.
 */
final class RaKlaviyo
{
    public static function available(): bool
    {
        return (bool) config('ra_klaviyo.enabled') && Schema::hasTable('ra_klaviyo_connections');
    }

    public static function connection(int $shop): ?object
    {
        return DB::table('ra_klaviyo_connections')->where('ra_shop_id', $shop)->first();
    }

    private static function http(string $key)
    {
        return Http::baseUrl(rtrim((string) config('ra_klaviyo.api'), '/'))->timeout((int) config('ra_klaviyo.timeout_seconds', 15))
            ->withHeaders(['Authorization' => 'Klaviyo-API-Key '.$key, 'revision' => (string) config('ra_klaviyo.revision'),
                'Accept' => 'application/vnd.api+json'])->contentType('application/vnd.api+json');
    }

    private static function client(object $c)
    {
        return self::http(Crypt::decryptString($c->api_key_encrypted));
    }

    public static function save(int $shop, int $actor, ?string $key, string $listId): void
    {
        $old = self::connection($shop);
        $key = trim((string) $key);
        if ($key === '' && !$old) throw ValidationException::withMessages(['api_key' => 'Paste your Klaviyo private API key.']);
        if ($key !== '' && !preg_match('/^pk_[A-Za-z0-9]{20,60}$/', $key)) throw ValidationException::withMessages(['api_key' => 'A Klaviyo private API key starts with pk_.']);
        if (!preg_match('/^[A-Za-z0-9]{4,20}$/', $listId = trim($listId))) throw ValidationException::withMessages(['list_id' => 'Paste the List ID from Klaviyo (Lists & segments, the list, Settings).']);
        try { $r = ($key !== '' ? self::http($key) : self::client($old))->get('/lists/'.rawurlencode($listId)); }
        catch (\Throwable) { throw ValidationException::withMessages(['api_key' => 'Couldn\'t reach Klaviyo. Try again in a minute.']); }
        if (in_array($r->status(), [401, 403], true)) throw ValidationException::withMessages(['api_key' => 'Klaviyo did not accept the key. It needs read and write access to Lists, Profiles and Subscriptions.']);
        if (!$r->successful()) throw ValidationException::withMessages(['list_id' => 'Klaviyo couldn\'t find that list.']);
        if ($old && $old->list_id !== $listId) DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)->update(['klaviyo_status' => null, 'klaviyo_synced_at' => null]);
        DB::table('ra_klaviyo_connections')->updateOrInsert(['ra_shop_id' => $shop], ['list_id' => $listId, 'list_name' => mb_substr((string) $r->json('data.attributes.name'), 0, 120),
            'last_error' => null, 'updated_at' => now()] + ($key !== '' ? ['api_key_encrypted' => Crypt::encryptString($key)] : [])
            + ($old ? [] : ['active' => false, 'created_by' => $actor, 'created_at' => now()]));
        self::audit($shop, $actor, 'klaviyo.saved', ['list' => $listId]);
    }

    public static function setActive(int $shop, int $actor, bool $on): void
    {
        abort_unless(self::connection($shop), 404);
        DB::table('ra_klaviyo_connections')->where('ra_shop_id', $shop)->update(['active' => $on, 'updated_at' => now()]);
        self::audit($shop, $actor, $on ? 'klaviyo.started' : 'klaviyo.paused', []);
    }

    public static function disconnect(int $shop, int $actor): void
    {
        DB::table('ra_klaviyo_connections')->where('ra_shop_id', $shop)->delete();
        DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)->update(['klaviyo_status' => null, 'klaviyo_synced_at' => null]);
        self::audit($shop, $actor, 'klaviyo.disconnected', []);
    }

    private static function job(string $type, string $listId, array $emails, array $consentAt = []): array
    {
        return ['data' => ['type' => $type, 'attributes' => ['profiles' => ['data' => array_map(fn ($e) => ['type' => 'profile', 'attributes' => ['email' => $e,
            'subscriptions' => ['email' => ['marketing' => array_filter(['consent' => $type === 'profile-subscription-bulk-create-job' ? 'SUBSCRIBED' : 'UNSUBSCRIBED',
                'consented_at' => $consentAt[$e] ?? null])]]]], $emails)]], 'relationships' => ['list' => ['data' => ['type' => 'list', 'id' => $listId]]]]];
    }

    public static function sync(?int $onlyShop = null): array
    {
        $counts = ['added' => 0, 'unsubscribed_there' => 0, 'unsubscribed_here' => 0, 'failed' => 0];
        if (!self::available()) return $counts;
        $conns = DB::table('ra_klaviyo_connections as c')->join('ra_shops as s', 's.id', '=', 'c.ra_shop_id')->where('s.status', 'approved')->where('c.active', true)
            ->when($onlyShop, fn ($q) => $q->where('c.ra_shop_id', $onlyShop))->get(['c.*']);
        foreach ($conns as $c) {
            $http = self::client($c); $error = null; $started = now();
            try {
                // 1. Unsubscribes made in Klaviyo come back first.
                $filter = 'equals(subscriptions.email.marketing.consent,"UNSUBSCRIBED")'.($c->pulled_until ? ',greater-than(updated,'.\Carbon\Carbon::parse($c->pulled_until)->utc()->format('Y-m-d\TH:i:s\Z').')' : '');
                $url = '/profiles?'.http_build_query(['filter' => 'and('.$filter.')', 'fields[profile]' => 'email', 'page[size]' => 100]);
                for ($i = 0; $url && $i < 20; $i++) {
                    $r = $http->get($url);
                    if (in_array($r->status(), [401, 403], true)) throw new \RuntimeException('Klaviyo refused the API key. Syncing was paused.');
                    if (!$r->successful()) throw new \RuntimeException('Klaviyo answered '.$r->status().'.');
                    $emails = array_filter(array_map(fn ($p) => strtolower((string) ($p['attributes']['email'] ?? '')), (array) $r->json('data')));
                    if ($emails) $counts['unsubscribed_here'] += DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $c->ra_shop_id)->whereIn('email', $emails)->where('status', 'subscribed')
                        ->update(['status' => 'unsubscribed', 'unsubscribed_at' => now(), 'unsubscribed_via' => 'klaviyo', 'klaviyo_status' => 'unsubscribed', 'klaviyo_synced_at' => now(), 'updated_at' => now()]);
                    $next = $r->json('links.next');
                    $url = $next ? preg_replace('#^https?://[^/]+/api#', '', (string) $next) : null;
                }
                // 2. Changed subscribers go out in bulk jobs.
                $rows = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $c->ra_shop_id)
                    ->where(fn ($q) => $q->whereNull('klaviyo_status')->orWhereColumn('klaviyo_status', '!=', 'status'))
                    ->orderBy('id')->limit((int) config('ra_klaviyo.batch', 100))->get();
                foreach (['subscribed' => 'profile-subscription-bulk-create-job', 'unsubscribed' => 'profile-subscription-bulk-delete-job'] as $status => $type) {
                    $group = $rows->where('status', $status);
                    if ($group->isEmpty()) continue;
                    $consent = $group->mapWithKeys(fn ($s) => [$s->email => $s->consent_at ? \Carbon\Carbon::parse($s->consent_at)->utc()->format('Y-m-d\TH:i:s\Z') : null])->all();
                    $res = $http->post('/'.str_replace('-job', '-jobs', $type), self::job($type, $c->list_id, $group->pluck('email')->all(), $status === 'subscribed' ? $consent : []));
                    if (!$res->successful()) { $counts['failed'] += $group->count(); continue; }
                    $counts[$status === 'subscribed' ? 'added' : 'unsubscribed_there'] += $group->count();
                    DB::table('ra_newsletter_subscribers')->whereIn('id', $group->pluck('id'))->update(['klaviyo_status' => $status, 'klaviyo_synced_at' => now()]);
                }
            } catch (\Throwable $e) {
                $error = $e instanceof \RuntimeException ? $e->getMessage() : 'Couldn\'t reach Klaviyo.';
            }
            DB::table('ra_klaviyo_connections')->where('id', $c->id)->update(['last_run_at' => now(), 'last_error' => $error ? mb_substr($error, 0, 255) : null,
                'active' => $error && str_contains($error, 'refused') ? false : $c->active, 'updated_at' => now()] + ($error ? [] : ['pulled_until' => $started]));
        }
        return $counts;
    }

    private static function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
