<?php

namespace App\Services\Connector;

use App\Models\User;
use App\Services\AgentPro\EvaVoice;
use App\Services\{RaMobileStaff, RaPrivacyLock, RaReviewerLogin};
use App\Support\RaPortalHosts;
use Illuminate\Support\Facades\{DB, Schema};

/** Which shops may connect an assistant, what the owner chose, and where it all lives. */
final class Connector
{
    /** @return array<string, array{name: string, shops: string, redirects: list<string>}> */
    public static function assistants(): array
    {
        return config('ra_connector.assistants');
    }

    public static function scoped(string $assistant): bool
    {
        return $assistant === 'chatgpt' || PilotConnector::supports($assistant);
    }

    public static function name(string $assistant): string
    {
        return self::assistants()[$assistant]['name'] ?? 'Assistant';
    }

    /** Is any shop named for any assistant? Until then every connector address answers "not found". */
    public static function live(): bool
    {
        foreach (self::assistants() as $key => $a) if ((!self::scoped($key) || $a['redirects'] !== []) && preg_match('/[1-9]|all/i', $a['shops'])) return Schema::hasTable('ra_connector_links');
        return false;
    }

    /** Repair Access named this shop. The owner still has to turn it on. */
    public static function offered(int $shop, string $assistant): bool
    {
        return $shop > 0 && isset(self::assistants()[$assistant]) && (!self::scoped($assistant) || self::assistants()[$assistant]['redirects'] !== []) && EvaVoice::named(self::assistants()[$assistant]['shops'], $shop) && Schema::hasTable('ra_connector_links');
    }

    /** @return list<string> */
    public static function offers(?User $u): array
    {
        return $u && $u->ra_shop_id ? array_values(array_filter(array_keys(self::assistants()), fn ($a) => self::offered((int) $u->ra_shop_id, $a))) : [];
    }

    /** What the owner chose, or how it starts for a shop that has not chosen yet. */
    public static function settings(int $shop, string $assistant): object
    {
        return DB::table('ra_connector_shops')->where('ra_shop_id', $shop)->where('assistant', $assistant)->first() ?? (object) ['enabled' => false, 'see_data' => self::startsSeeing($assistant)];
    }

    private static function startsSeeing(string $assistant): bool
    {
        return (bool) (self::assistants()[$assistant]['sees'] ?? false);
    }

    public static function on(int $shop, string $assistant): bool
    {
        return self::offered($shop, $assistant) && (bool) self::settings($shop, $assistant)->enabled;
    }

    /** May the assistant be told customer details, stock, costs and sales? The owner's switch, and never while the assistant itself is off. */
    public static function sees(int $shop, string $assistant): bool
    {
        $s = self::settings($shop, $assistant);
        return $s->enabled && $s->see_data;
    }

    /** One of the owner's two switches. Turning the connector off ends every connection at once. */
    public static function set(User $owner, string $assistant, string $what, bool $to): void
    {
        abort_if(PilotConnector::supports($assistant) && $what !== 'enabled', 403);
        abort_unless($owner->ra_role === 'owner' && self::offered((int) $owner->ra_shop_id, $assistant) && in_array($what, ['enabled', 'see_data'], true), 403);
        DB::transaction(function () use ($owner, $assistant, $what, $to) {
            DB::table('ra_connector_shops')->insertOrIgnore(['ra_shop_id' => $owner->ra_shop_id, 'assistant' => $assistant, 'enabled' => false, 'see_data' => self::startsSeeing($assistant), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_connector_shops')->where('ra_shop_id', $owner->ra_shop_id)->where('assistant', $assistant)->update([$what => $to, 'changed_by' => $owner->id, 'updated_at' => now()]);
            if ($what === 'enabled' && !$to) Links::end(DB::table('ra_connector_links')->where('ra_shop_id', $owner->ra_shop_id)->where('assistant', $assistant), 'switched_off');
            self::audit($owner, 'connector.'.($what === 'enabled' ? 'switch' : 'see_data').($to ? '_on' : '_off'), ['assistant' => $assistant]);
        });
    }

    /** A person who could use a connection at all, apart from the owner's switch. */
    public static function eligible(User $u): bool
    {
        return app(RaMobileStaff::class)->eligible($u) && !RaReviewerLogin::is($u) && !RaPrivacyLock::active((int) $u->ra_shop_id);
    }

    // ---- addresses --------------------------------------------------------------------------------------------

    /** The web address every shop's connector is on, without a slash at the end. */
    public static function base(): string
    {
        if (($u = rtrim(trim((string) config('ra_connector.url')), '/')) !== '') return $u;
        if (RaPortalHosts::enabled() && ($h = RaPortalHosts::host(RaPortalHosts::STAFF)) !== '') return 'https://'.$h;
        return rtrim((string) config('app.url'), '/');
    }

    public static function url(): string
    {
        return self::base().'/mcp';
    }

    /** A page a person opens themselves. */
    public static function page(string $path): string
    {
        return self::base().$path;
    }

    public static function audit(User $u, string $action, array $details = []): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** One line in the shop's own list of what an assistant did. A page or a tool, never a customer. */
    public static function log(object $link, string $did, string $outcome, ?string $where = null, ?string $ref = null): void
    {
        DB::table('ra_connector_log')->insert(['ra_shop_id' => $link->ra_shop_id, 'user_id' => $link->user_id, 'link_id' => $link->id, 'assistant' => $link->assistant,
            'did' => mb_substr($did, 0, 40), 'where_to' => $where === null ? null : mb_substr($where, 0, 120), 'ref' => $ref, 'outcome' => $outcome, 'created_at' => now()]);
    }
}
