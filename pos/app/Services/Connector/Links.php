<?php

namespace App\Services\Connector;

use App\Models\User;
use App\Services\RaMobileStaff;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\{Carbon, Str};

/**
 * Connections: OAuth 2.1 with the person's own POS login. A program registers itself, sends the person to the POS to sign in (password and
 * two-step code as always) and gets a short-lived key, renewed with a second key that changes each time. Only hashes are kept. Each call
 * checks the person again, so a changed password or role, an archived login or a switched-off shop ends the connection at once.
 */
final class Links
{
    private static function secret(string $kind): string
    {
        return $kind.rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
    }

    // ---- programs ---------------------------------------------------------------------------------------------

    /** Which assistant an address belongs to, or null: nothing else may receive a sign-in. */
    public static function assistantFor(string $redirect): ?string
    {
        foreach (Connector::assistants() as $key => $a) if (in_array($redirect, $a['redirects'], true)) return $key;
        // A program on the person's own computer. Off unless the server says so.
        return config('ra_connector.loopback') && preg_match('~^http://(localhost|127\.0\.0\.1)(:\d{1,5})?/[A-Za-z0-9/_-]*$~D', $redirect) ? 'claude' : null;
    }

    /** @param list<string> $redirects */
    public static function register(string $name, array $redirects): ?object
    {
        $who = array_unique(array_map(fn ($r) => is_string($r) ? self::assistantFor($r) : null, $redirects));
        if (!$redirects || count($redirects) > 5 || count($who) !== 1 || $who[0] === null) return null;
        if (PilotConnector::supports($who[0])) {
            if (count($redirects) !== 1) return null;
            $name = Connector::name($who[0]);
        }
        // Nobody signed in with these within a day, so they lead nowhere.
        DB::table('ra_connector_clients')->whereNull('used_at')->where('created_at', '<', now()->subDay())->limit(200)->delete();
        $id = DB::table('ra_connector_clients')->insertGetId(['client_id' => self::secret('raclient_'), 'assistant' => $who[0], 'name' => mb_substr(trim(strip_tags($name)) ?: Connector::name($who[0]), 0, 80),
            'redirects' => json_encode(array_values($redirects)), 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_connector_clients')->find($id);
    }

    /** The program behind a sign-in request, only when the address it wants the answer on is one it registered. */
    public static function client(?string $id, ?string $redirect): ?object
    {
        $c = is_string($id) ? DB::table('ra_connector_clients')->where('client_id', $id)->first() : null;
        if (!$c || !is_string($redirect) || self::assistantFor($redirect) !== $c->assistant) return null;
        // On the person's own computer the port may differ each time (RFC 8252).
        $plain = fn ($r) => preg_replace('~^(http://(?:localhost|127\.0\.0\.1)):\d+~', '$1', $r);
        return in_array($plain($redirect), array_map($plain, json_decode($c->redirects, true)), true) ? $c : null;
    }

    // ---- signing in -------------------------------------------------------------------------------------------

    public static function code(User $u, object $client, string $redirect, string $challenge): string
    {
        $code = self::secret('racode_');
        DB::table('ra_connector_codes')->where('expires_at', '<', now()->subDay())->limit(200)->delete();
        DB::table('ra_connector_codes')->insert(['code_hash' => hash('sha256', $code), 'client_id' => $client->id, 'user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'redirect' => $redirect,
            'challenge' => $challenge, 'resource' => Connector::url(), 'credential_stamp' => RaMobileStaff::stamp($u), 'expires_at' => now()->addMinutes((int) config('ra_connector.code_minutes')), 'created_at' => now(), 'updated_at' => now()]);
        return $code;
    }

    /** Swaps the code for a connection, once. @return array|null the answer to the program, or null when it is refused */
    public static function swap(string $code, string $clientId, string $redirect, string $verifier, string $resource = '', string $scope = ''): ?array
    {
        return DB::transaction(function () use ($code, $clientId, $redirect, $verifier, $resource, $scope) {
            $c = DB::table('ra_connector_codes')->where('code_hash', hash('sha256', $code))->lockForUpdate()->first();
            if (!$c) return null;
            if ($c->used_at) { // somebody else had it first: end what it made
                if ($c->link_id) self::end(DB::table('ra_connector_links')->where('id', $c->link_id), 'code_reused');
                return null;
            }
            $client = DB::table('ra_connector_clients')->find($c->client_id);
            $ok = $client && hash_equals($client->client_id, $clientId) && hash_equals($c->redirect, $redirect) && now()->lessThan($c->expires_at)
                && preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $verifier) && hash_equals($c->challenge, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
            if (!$ok) return null;
            if (Connector::scoped($client->assistant) && (!ChatGptConnector::exactResource($resource) || !hash_equals((string) $c->resource, $resource) || self::assistantFor($redirect) !== $client->assistant || !in_array($scope, ['', 'pos'], true))) return null;
            $u = User::find($c->user_id);
            if (!$u || !Connector::eligible($u) || !Connector::on((int) $u->ra_shop_id, $client->assistant) || !hash_equals($c->credential_stamp, RaMobileStaff::stamp($u))) return null;
            // One connection for a person in one program: connecting again takes the place of the old one.
            self::end(DB::table('ra_connector_links')->where('user_id', $u->id)->where('client_id', $client->id), 'connected_again');
            $id = DB::table('ra_connector_links')->insertGetId(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'client_id' => $client->id, 'assistant' => $client->assistant,
                'credential_stamp' => $c->credential_stamp, 'resource' => Connector::scoped($client->assistant) ? $resource : null, 'scope' => Connector::scoped($client->assistant) ? 'pos' : null, 'expires_at' => now()->addDays((int) config('ra_connector.link_days')), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_connector_codes')->where('id', $c->id)->update(['used_at' => now(), 'link_id' => $id, 'updated_at' => now()]);
            DB::table('ra_connector_clients')->where('id', $client->id)->update(['used_at' => now()]);
            Connector::audit($u, 'connector.connected', ['link_id' => $id, 'assistant' => $client->assistant]);
            DB::table('ra_connector_log')->where('ra_shop_id', $u->ra_shop_id)->where('created_at', '<', now()->subDays(180))->delete();
            return self::keys($id);
        });
    }

    /** New keys for a connection. The key that asked for them stops working, apart from a minute for an answer that got lost. */
    public static function renew(string $refresh, string $clientId, string $resource = '', string $scope = ''): ?array
    {
        return DB::transaction(function () use ($refresh, $clientId, $resource, $scope) {
            $h = hash('sha256', $refresh);
            $l = DB::table('ra_connector_links')->where(fn ($q) => $q->where('refresh_hash', $h)->orWhere('last_refresh_hash', $h))->lockForUpdate()->first();
            if (!$l || $l->revoked_at || !DB::table('ra_connector_clients')->where('id', $l->client_id)->where('client_id', $clientId)->exists()) return null;
            if (Connector::scoped($l->assistant) && (!ChatGptConnector::exactResource($resource) || !hash_equals((string) $l->resource, $resource) || $l->scope !== 'pos' || !in_array($scope, ['', 'pos'], true))) return null;
            if (!hash_equals((string) $l->refresh_hash, $h) && Carbon::parse($l->refreshed_at)->lessThan(now()->subMinute())) {
                self::end(DB::table('ra_connector_links')->where('id', $l->id), 'key_reused'); // two holders of one key: neither may stay
                return null;
            }
            return self::person($l) ? self::keys($l->id, $l->refresh_hash) : null;
        });
    }

    private static function keys(int $id, ?string $used = null): array
    {
        [$access, $refresh] = [self::secret('raconn_'), self::secret('rarenew_')]; $min = (int) config('ra_connector.token_minutes');
        DB::table('ra_connector_links')->where('id', $id)->update(['access_hash' => hash('sha256', $access), 'access_until' => now()->addMinutes($min), 'refresh_hash' => hash('sha256', $refresh),
            'last_refresh_hash' => $used, 'refreshed_at' => now(), 'updated_at' => now()]);
        return ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => $min * 60, 'refresh_token' => $refresh, 'scope' => 'pos'];
    }

    // ---- using it ---------------------------------------------------------------------------------------------

    /** @return array{0: User, 1: object}|null who is calling, and their connection */
    public static function who(?string $bearer): ?array
    {
        if (!is_string($bearer) || !preg_match('/^raconn_[A-Za-z0-9_-]{48}$/D', $bearer)) return null;
        $l = DB::table('ra_connector_links')->where('access_hash', hash('sha256', $bearer))->first();
        if (!$l || $l->revoked_at || now()->greaterThanOrEqualTo($l->access_until) || !$u = self::person($l)) return null;
        if (!$l->last_used_at || now()->diffInMinutes($l->last_used_at, true) >= 1) DB::table('ra_connector_links')->where('id', $l->id)->update(['last_used_at' => now()]);
        return [$u, $l];
    }

    /** The connection's person, if everything about them is as it was when they connected. Ends it if not. */
    public static function person(object $l): ?User
    {
        $u = User::find($l->user_id);
        $why = match (true) {
            now()->greaterThan($l->expires_at), $l->last_used_at && now()->subDays((int) config('ra_connector.idle_days'))->greaterThan($l->last_used_at) => 'expired',
            !$u, (int) $u->ra_shop_id !== (int) $l->ra_shop_id, !app(RaMobileStaff::class)->eligible($u), !hash_equals($l->credential_stamp, RaMobileStaff::stamp($u)) => 'account_changed',
            default => null,
        };
        if ($why) { self::end(DB::table('ra_connector_links')->where('id', $l->id), $why); return null; }
        // The shop's switch or a Privacy Lock stops it for now. The owner's own switch ends connections itself (Connector::set).
        if (Connector::scoped($l->assistant)) {
            if (!ChatGptConnector::exactResource((string) ($l->resource ?? '')) || ($l->scope ?? null) !== 'pos') return null;
            $redirects = json_decode((string) DB::table('ra_connector_clients')->where('id', $l->client_id)->where('assistant', $l->assistant)->value('redirects'), true);
            if (!is_array($redirects) || !$redirects || array_diff($redirects, Connector::assistants()[$l->assistant]['redirects'])) return null;
        }
        return Connector::on((int) $l->ra_shop_id, $l->assistant) && Connector::eligible($u) ? $u : null;
    }

    /** The person themselves, or the owner for anyone in the shop. */
    public static function disconnect(User $by, int $id): bool
    {
        $q = DB::table('ra_connector_links')->where('id', $id)->where('ra_shop_id', $by->ra_shop_id)->whereNull('revoked_at');
        if ($by->ra_role !== 'owner') $q->where('user_id', $by->id);
        if (!$l = $q->first()) return false;
        self::end(DB::table('ra_connector_links')->where('id', $l->id), 'disconnected');
        Connector::audit($by, 'connector.disconnected', ['link_id' => $l->id, 'user_id' => $l->user_id, 'assistant' => $l->assistant]);
        return true;
    }

    /** A program giving its own key back. */
    public static function giveBack(string $token): void
    {
        $h = hash('sha256', $token);
        self::end(DB::table('ra_connector_links')->where(fn ($q) => $q->where('access_hash', $h)->orWhere('refresh_hash', $h)), 'disconnected');
    }

    /** Ends connections and everything they left waiting. */
    public static function end(Builder $q, string $why): void
    {
        $ids = $q->whereNull('revoked_at')->pluck('id')->all();
        if (!$ids) return;
        DB::table('ra_connector_links')->whereIn('id', $ids)->update(['revoked_at' => now(), 'revoke_reason' => $why, 'access_hash' => null, 'updated_at' => now()]);
        DB::table('ra_connector_requests')->whereIn('link_id', $ids)->where('status', 'waiting')->update(['status' => 'expired', 'updated_at' => now()]);
        foreach ($ids as $id) Runner::forget((int) $id);
    }

    /** Has this person a connection that could be waiting for them? Asked on every POS page, so it stops at the switch first. */
    public static function has(?User $u): bool
    {
        return Connector::offers($u) !== [] && DB::table('ra_connector_links')->where('user_id', $u->id)->whereNull('revoked_at')->exists();
    }

    public static function of(User $u, bool $shop): \Illuminate\Support\Collection
    {
        return DB::table('ra_connector_links as l')->join('users as u', 'u.id', '=', 'l.user_id')->where('l.ra_shop_id', $u->ra_shop_id)->whereNull('l.revoked_at')->where('l.expires_at', '>', now())
            ->when(!$shop, fn ($q) => $q->where('l.user_id', $u->id))->orderByDesc('l.last_used_at')->limit(200)->get(['l.id', 'l.user_id', 'l.assistant', 'l.last_used_at', 'l.created_at', 'u.name', 'u.ra_role']);
    }
}
