<?php

namespace App\Services;

use App\Models\User;
use App\Services\Switching\RaSwitchImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moving a shop over from another POS. Nothing is copied before the owner agrees in writing to exactly what; every file still has
 * its own preview; the shared browser needs the owner's click for each permission and ends with the move. We never ask for,
 * see or keep the old system's password.
 */
final class RaShopMove
{
    public const COVERS = ['customers' => 'Customers', 'products' => 'Products and stock', 'tickets' => 'Repair tickets', 'invoices' => 'Past sales and invoices', 'layout' => 'A similar button layout'];

    public static function enabled(): bool
    {
        return (bool) config('ra_shop_move.enabled') && (bool) config('ra_switch_import.enabled') && Schema::hasTable('ra_shop_moves');
    }

    public static function agreement(string $system): string
    {
        return 'I own or manage this shop and its account with '.($system === 'other' ? 'our old system' : RaSwitchImport::SYSTEMS[$system]).'. I have the right to share the records ticked above. '
            .'Repair Access may copy them into my shop here, only to set my shop up. I can stop at any time.';
    }

    public static function open(int $shop): ?object
    {
        $m = DB::table('ra_shop_moves')->where('ra_shop_id', $shop)->where('status', 'open')->orderByDesc('id')->first();
        if ($m) $m->covers = json_decode($m->covers, true) ?: [];
        return $m;
    }

    /** @param list<string> $covers */
    public static function start(User $u, string $system, array $covers, string $name): void
    {
        $shop = (int) $u->ra_shop_id;
        DB::transaction(function () use ($u, $shop, $system, $covers, $name) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            abort_if(self::open($shop), 409, 'A move is already open.');
            $id = DB::table('ra_shop_moves')->insertGetId(['ra_shop_id' => $shop, 'user_id' => $u->id, 'source_system' => $system,
                'covers' => json_encode(array_values(array_intersect(array_keys(self::COVERS), $covers))), 'agreed_name' => $name, 'agreed_text' => self::agreement($system),
                'agreed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            self::audit($u, 'shop_move.agreed', ['move_id' => $id, 'system' => $system, 'covers' => $covers]);
        }, 3);
    }

    /** What has come over since this move started. kind => number of records */
    public static function copied(object $m): array
    {
        $out = array_fill_keys(array_keys(RaSwitchImport::KINDS), null);
        foreach (DB::table('ra_switch_imports')->where('ra_shop_id', $m->ra_shop_id)->where('source_system', $m->source_system)->where('status', 'imported')->where('imported_at', '>=', $m->agreed_at)->get(['kind', 'result']) as $i) {
            $out[$i->kind] = ($out[$i->kind] ?? 0) + (int) (json_decode((string) $i->result, true)[$i->kind] ?? 0);
        }
        return $out;
    }

    public static function browserReady(): bool
    {
        return RaBrowserAssist::available();
    }

    public static function session(object $m): ?object
    {
        return $m->session_id && self::browserReady() ? app(RaBrowserAssist::class)->find((int) $m->session_id) : null;
    }

    /** Opens a shared-browser session with Soft Access support and returns its one-time code. Nothing is shared until the owner allows it. */
    public static function share(User $u, object $m): string
    {
        abort_unless(self::browserReady(), 404);
        $ba = app(RaBrowserAssist::class);
        if ($old = self::session($m)) $ba->end($old, 'customer', $u->id);
        $ai = RaMoveAgent::aiAllowed($m);
        [$s, $code] = $ba->createForMove((int) $u->id, 'Moving '.(string) DB::table('ra_shops')->where('id', $m->ra_shop_id)->value('name').' from '.RaSwitchImport::SYSTEMS[$m->source_system], $ai);
        DB::table('ra_shop_moves')->where('id', $m->id)->update(['session_id' => $s->id, 'updated_at' => now()]);
        self::audit($u, 'shop_move.browser_opened', ['move_id' => $m->id, 'session_id' => $s->id]);
        return $code;
    }

    /** @return array{key: string, own: ?array, name: string, menu: list<string>, on: array<string, string>}|null */
    public static function suggestion(User $u, object $m): ?array
    {
        $plan = RaMoveAgent::offered($m) ? RaMoveAgent::plan($m) : null;
        $key = $plan['base'] ?? config('ra_shop_move.layouts.'.$m->source_system);
        if (!$key || !in_array('layout', $m->covers, true) || !RaShopLayouts::canChoose($u)) return null;
        $own = $plan ? array_intersect_key($plan, ['menu' => 1, 'basket_left' => 1, 'big_tiles' => 1]) : null;
        $menu = RaShopLayouts::menuNames($u, array_merge(RaShopLayouts::def($key), $own ?? []));
        return ['key' => $key, 'own' => $own, 'match' => array_values(array_filter(array_map(fn ($p) => isset($menu[$p[1]]) ? [$p[0], $menu[$p[1]]] : null, $plan['match'] ?? []))), 'missing' => $plan['missing'] ?? [],
            'name' => config("ra_layouts.list.$key.name"), 'menu' => array_values($menu), 'on' => RaShopLayouts::toSwitchOn((int) $u->ra_shop_id, $key)];
    }

    /** @param list<string> $features */
    public static function applyLayout(User $u, object $m, array $features): void
    {
        $s = self::suggestion($u, $m);
        abort_if(!$s || $m->layout_before, 409);
        $shop = (int) $u->ra_shop_id;
        DB::transaction(function () use ($u, $m, $features, $s, $shop) {
            $before = ['layout' => RaShopLayouts::saved($shop), 'edition' => RaShopLayouts::edition($shop), 'style' => RaStarterMenus::style($shop), 'on' => array_values(array_intersect($features, array_keys($s['on']))),
                'custom' => DB::table('ra_shop_layouts')->where('ra_shop_id', $shop)->first()->custom ?? null, 'prefs' => RaMenuPrefs::get($shop)];
            RaShopLayouts::choose($u, $s['key'], $features);
            if ($s['own']) {
                DB::table('ra_shop_layouts')->where('ra_shop_id', $shop)->update(['custom' => json_encode($s['own']), 'updated_at' => now()]);
                RaMenuPrefs::put($shop, (int) $u->id, ['menu_order' => [], 'hidden' => array_diff($before['prefs']['hidden'], $s['own']['menu'])]);
            }
            DB::table('ra_shop_moves')->where('id', $m->id)->update(['layout_before' => json_encode($before), 'updated_at' => now()]);
        }, 3);
    }

    public static function undoLayout(User $u, object $m): void
    {
        $b = json_decode((string) $m->layout_before, true);
        abort_unless($b, 409);
        $shop = (int) $u->ra_shop_id;
        DB::transaction(function () use ($u, $m, $b, $shop) {
            RaShopLayouts::choose($u, $b['layout'], []);
            if (($b['edition'] ?? 2) === 1 && Schema::hasColumn('ra_shop_layouts', 'edition')) DB::table('ra_shop_layouts')->where('ra_shop_id', $shop)->update(['edition' => 1]);
            if (!empty($b['custom'])) DB::table('ra_shop_layouts')->where('ra_shop_id', $shop)->update(['custom' => $b['custom']]);
            if (isset($b['prefs'])) RaMenuPrefs::put($shop, (int) $u->id, ['menu_order' => $b['prefs']['order'], 'hidden' => $b['prefs']['hidden']]);
            if ($b['style'] === 'full') RaStarterMenus::setStyle($shop, false);
            if ($b['on']) app(RaFeaturePreferences::class)->apply($shop, (int) $u->id, array_fill_keys($b['on'], false), null, ['undo' => 'shop_move']);
            DB::table('ra_shop_moves')->where('id', $m->id)->update(['layout_before' => null, 'updated_at' => now()]);
        }, 3);
    }

    /** Ends the shared browser and removes files that were uploaded but never imported. Records already brought over stay. */
    public static function end(User $u, object $m, string $status, ?string $missing = null): void
    {
        if ($s = self::session($m)) app(RaBrowserAssist::class)->end($s, 'customer', $u->id);
        DB::transaction(function () use ($u, $m, $status, $missing) {
            DB::table('ra_switch_imports')->where('ra_shop_id', $m->ra_shop_id)->where('source_system', $m->source_system)->where('status', 'uploaded')->where('created_at', '>=', $m->agreed_at)->delete();
            DB::table('ra_shop_moves')->where('id', $m->id)->update(['status' => $status, 'missing' => $missing, 'ended_at' => now(), 'updated_at' => now()]);
            self::audit($u, 'shop_move.'.$status, ['move_id' => $m->id]);
        }, 3);
    }

    private static function audit(User $u, string $action, array $d): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => $action, 'details' => json_encode($d), 'created_at' => now(), 'updated_at' => now()]);
    }
}
