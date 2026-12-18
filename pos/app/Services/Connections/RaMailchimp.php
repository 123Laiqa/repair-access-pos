<?php

namespace App\Services\Connections;

use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Sends newsletter subscribers (people who gave consent on the website or app) to the shop's own Mailchimp audience,
 * and brings Mailchimp unsubscribes back. Nobody is ever re-subscribed: new members are added with status_if_new only,
 * and an unsubscribe on either side is copied to the other.
 */
final class RaMailchimp
{
    public static function available(): bool
    {
        return (bool) config('ra_mailchimp.enabled') && Schema::hasTable('ra_mailchimp_connections');
    }

    public static function connection(int $shop): ?object
    {
        return DB::table('ra_mailchimp_connections')->where('ra_shop_id', $shop)->first();
    }

    private static function http(string $key, string $dc)
    {
        return Http::baseUrl('https://'.$dc.'.api.mailchimp.com/3.0')->timeout((int) config('ra_mailchimp.timeout_seconds', 15))
            ->acceptJson()->asJson()->withBasicAuth('repairaccess', $key);
    }

    private static function client(object $c)
    {
        return self::http(Crypt::decryptString($c->api_key_encrypted), $c->data_centre);
    }

    /** Check the key and audience, then save. The key is stored encrypted and never shown again. */
    public static function save(int $shop, int $actor, ?string $key, string $listId): void
    {
        $old = self::connection($shop);
        $key = trim((string) $key);
        if ($key === '' && !$old) throw ValidationException::withMessages(['api_key' => 'Paste your Mailchimp API key.']);
        if ($key !== '' && !preg_match('/^[a-f0-9]{32}-([a-z]{2,4}[0-9]{1,3})$/', $key, $m)) throw ValidationException::withMessages(['api_key' => 'A Mailchimp API key looks like 32 letters and numbers, a dash, then something like us21.']);
        if (!preg_match('/^[a-z0-9]{6,20}$/i', $listId = trim($listId))) throw ValidationException::withMessages(['list_id' => 'Paste the Audience ID from Mailchimp (Audience, Settings, Audience name and defaults).']);
        $dc = $key !== '' ? $m[1] : $old->data_centre;
        $http = $key !== '' ? self::http($key, $dc) : self::client($old);
        $r = $http->get('/lists/'.rawurlencode($listId), ['fields' => 'id,name']);
        if (in_array($r->status(), [401, 403], true)) throw ValidationException::withMessages(['api_key' => 'Mailchimp did not accept the API key.']);
        if (!$r->successful()) throw ValidationException::withMessages(['list_id' => 'Mailchimp couldn\'t find that audience.']);
        $row = ['data_centre' => $dc, 'list_id' => $listId, 'list_name' => mb_substr((string) $r->json('name'), 0, 120), 'last_error' => null, 'updated_at' => now()]
            + ($key !== '' ? ['api_key_encrypted' => Crypt::encryptString($key)] : []);
        // A different audience starts fresh: everyone is offered again (still without re-subscribing anyone).
        if ($old && $old->list_id !== $listId) DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)->update(['mailchimp_status' => null, 'mailchimp_synced_at' => null]);
        DB::table('ra_mailchimp_connections')->updateOrInsert(['ra_shop_id' => $shop], $row + ($old ? [] : ['active' => false, 'created_by' => $actor, 'created_at' => now()]));
        self::audit($shop, $actor, 'mailchimp.saved', ['list' => $listId]);
    }

    public static function setActive(int $shop, int $actor, bool $on): void
    {
        abort_unless(self::connection($shop), 404);
        DB::table('ra_mailchimp_connections')->where('ra_shop_id', $shop)->update(['active' => $on, 'updated_at' => now()]);
        self::audit($shop, $actor, $on ? 'mailchimp.started' : 'mailchimp.paused', []);
    }

    public static function disconnect(int $shop, int $actor): void
    {
        DB::table('ra_mailchimp_connections')->where('ra_shop_id', $shop)->delete();
        DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $shop)->update(['mailchimp_status' => null, 'mailchimp_synced_at' => null]);
        self::audit($shop, $actor, 'mailchimp.disconnected', []);
    }

    /** Pull Mailchimp unsubscribes, then push changed subscribers. Returns counts. */
    public static function sync(?int $onlyShop = null): array
    {
        $counts = ['added' => 0, 'unsubscribed_there' => 0, 'unsubscribed_here' => 0, 'failed' => 0];
        if (!self::available()) return $counts;
        $conns = DB::table('ra_mailchimp_connections as c')->join('ra_shops as s', 's.id', '=', 'c.ra_shop_id')->where('s.status', 'approved')->where('c.active', true)
            ->when($onlyShop, fn ($q) => $q->where('c.ra_shop_id', $onlyShop))->get(['c.*']);
        foreach ($conns as $c) {
            $http = self::client($c);
            $error = null;
            $started = now();
            try {
                // 1. Unsubscribes made in Mailchimp come back first, so they are never overwritten.
                $q = ['status' => 'unsubscribed', 'fields' => 'members.email_address', 'count' => 1000];
                if ($c->pulled_until) $q['since_last_changed'] = \Carbon\Carbon::parse($c->pulled_until)->utc()->format('c');
                $r = $http->get('/lists/'.rawurlencode($c->list_id).'/members', $q);
                if (in_array($r->status(), [401, 403], true)) throw new \RuntimeException('Mailchimp refused the API key. Syncing was paused.');
                if (!$r->successful()) throw new \RuntimeException('Mailchimp answered '.$r->status().'.');
                foreach ((array) $r->json('members') as $m) {
                    $email = strtolower((string) ($m['email_address'] ?? ''));
                    $counts['unsubscribed_here'] += DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $c->ra_shop_id)->where('email', $email)->where('status', 'subscribed')
                        ->update(['status' => 'unsubscribed', 'unsubscribed_at' => now(), 'unsubscribed_via' => 'mailchimp', 'mailchimp_status' => 'unsubscribed', 'mailchimp_synced_at' => now(), 'updated_at' => now()]);
                }
                // 2. Changed subscribers go out.
                $rows = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $c->ra_shop_id)
                    ->where(fn ($q) => $q->whereNull('mailchimp_status')->orWhereColumn('mailchimp_status', '!=', 'status'))
                    ->orderBy('id')->limit((int) config('ra_mailchimp.batch', 200))->get();
                foreach ($rows as $s) {
                    $path = '/lists/'.rawurlencode($c->list_id).'/members/'.md5(strtolower($s->email));
                    if ($s->status === 'subscribed') {
                        $res = $http->put($path, ['email_address' => $s->email, 'status_if_new' => 'subscribed']);
                        if (!$res->successful()) { $counts['failed']++; continue; }
                        $there = (string) $res->json('status');
                        if ($there !== 'subscribed') {
                            // Already unsubscribed (or cleaned) in Mailchimp: respect it here too.
                            DB::table('ra_newsletter_subscribers')->where('id', $s->id)->update(['status' => 'unsubscribed', 'unsubscribed_at' => now(), 'unsubscribed_via' => 'mailchimp',
                                'mailchimp_status' => 'unsubscribed', 'mailchimp_synced_at' => now(), 'updated_at' => now()]);
                            $counts['unsubscribed_here']++;
                            continue;
                        }
                        $counts['added']++;
                    } else {
                        $res = $http->patch($path, ['status' => 'unsubscribed']);
                        if (!$res->successful() && $res->status() !== 404) { $counts['failed']++; continue; }
                        $counts['unsubscribed_there']++;
                    }
                    DB::table('ra_newsletter_subscribers')->where('id', $s->id)->update(['mailchimp_status' => $s->status, 'mailchimp_synced_at' => now()]);
                }
            } catch (\Throwable $e) {
                $error = $e instanceof \RuntimeException ? $e->getMessage() : 'Couldn\'t reach Mailchimp.';
            }
            DB::table('ra_mailchimp_connections')->where('id', $c->id)->update(['last_run_at' => now(), 'last_error' => $error ? mb_substr($error, 0, 255) : null,
                'active' => $error && str_contains($error, 'refused') ? false : $c->active] + ($error ? [] : ['pulled_until' => $started]) + ['updated_at' => now()]);
        }
        return $counts;
    }

    private static function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
