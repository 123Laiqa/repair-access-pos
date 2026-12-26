<?php

namespace App\Services\Prices;

use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * The columns of the Buy and Sell tabs. Buy grades (A, B, C) say what a phone the shop sells is like; Sell conditions
 * (Excellent, Good, Fair, Faulty) say what a customer's phone is like. Two separate lists since 26 Dec 2026.
 * Sell conditions stay in ra_trade_conditions, where Sell To Us and the website already read them.
 */
final class RaPriceGrades
{
    public const SIDES = ['buy' => 'ra_buy_grades', 'sell' => 'ra_trade_conditions'];

    public static function on(int $shop): bool
    {
        $s = trim((string) config('ra_price_page.shops'));
        return $shop > 0 && ($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true)) && Schema::hasTable('ra_price_page_shops');
    }

    /** Has this shop's old single list been split in two? Its names stay split even if the page is switched off again. */
    public static function split(int $shop): bool
    {
        return Schema::hasTable('ra_price_page_shops') && DB::table('ra_price_page_shops')->where('ra_shop_id', $shop)->exists();
    }

    public static function fold(?string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $s) ?? (string) $s));
    }

    public static function hash(string $s): string
    {
        return hash('sha256', self::fold($s));
    }

    /** "A" is written "Grade A" on its own, as on a phone's name or the website. */
    public static function label(string $name): string
    {
        return mb_strlen($name) === 1 ? "Grade $name" : $name;
    }

    public static function plain(string $label): string
    {
        return preg_match('/^Grade (.)$/u', $label, $m) ? $m[1] : $label;
    }

    private static function reject(string $why, string $field = 'name'): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }

    /** @return array<string, array{id: int, side: string, name: string, label: string, std: ?string, lines: list<string>, on: bool}> by key: b12 or s34 */
    public static function columns(int $shop, ?string $side = null): array
    {
        $out = [];
        if ($side !== 'buy') foreach (DB::table('ra_trade_conditions')->where('ra_shop_id', $shop)->whereNotNull('page_sort')->orderBy('page_sort')->orderBy('id')->get() as $c)
            $out['s'.$c->id] = ['id' => (int) $c->id, 'side' => 'sell', 'name' => $c->name, 'label' => $c->name, 'std' => $c->standard, 'lines' => json_decode($c->bullets, true) ?: [], 'on' => (bool) $c->active];
        if ($side !== 'sell') foreach (DB::table('ra_buy_grades')->where('ra_shop_id', $shop)->whereNotNull('page_sort')->orderBy('page_sort')->orderBy('id')->get() as $g)
            $out['b'.$g->id] = ['id' => (int) $g->id, 'side' => 'buy', 'name' => $g->name, 'label' => self::label($g->name), 'std' => $g->standard, 'lines' => $g->words === '' ? [] : [$g->words], 'on' => true];
        return $out;
    }

    // ---------------------------------------------------------------- moving a shop over

    /**
     * Splits the shop's five shared conditions into Buy grades and Sell conditions, once. Prices never move: a Sell price
     * follows its condition's id, and a phone keeps its price while its grade gets the new name.
     * Names a shop chose itself are kept. Brand new, and Faulty phones for sale, keep their prices but have no column.
     */
    public static function splitShop(int $shop): void
    {
        if (self::split($shop)) return;
        DB::transaction(function () use ($shop) {
            if (!DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id'])) return;
            if (DB::table('ra_price_page_shops')->where('ra_shop_id', $shop)->exists()) return;
            $old = config('ra_device_sheet.conditions');
            $rows = DB::table('ra_trade_conditions')->where('ra_shop_id', $shop)->get();
            $std = $rows->whereNotNull('standard')->keyBy('standard');
            $before = ['conditions' => $rows->map(fn ($c) => ['id' => (int) $c->id, 'name' => $c->name, 'standard' => $c->standard])->values()->all(), 'phones' => []];

            // ---- Buy: phones for sale
            $sort = 0;
            $grades = [];
            foreach (config('ra_price_page.columns.buy') as $g) {
                $mine = $std->get($g['from']);
                $own = $mine && !in_array(self::fold($mine->name), array_map(self::fold(...), [$old[$g['from']]['name'], ...$old[$g['from']]['also']]), true);
                $name = $own ? mb_substr($mine->name, 0, 40) : $g['name'];
                $words = $mine ? mb_substr(implode(' ', json_decode($mine->bullets, true) ?: []), 0, 500) : '';
                DB::table('ra_buy_grades')->insert(['ra_shop_id' => $shop, 'name' => $name, 'name_key' => self::hash($name), 'standard' => $g['from'], 'words' => $words !== '' ? $words : $g['words'],
                    'page_sort' => ++$sort, 'created_at' => now(), 'updated_at' => now()]);
                foreach ([$old[$g['from']]['name'], ...$old[$g['from']]['also'], ...($mine ? [$mine->name] : [])] as $n) $grades[self::fold($n)] = self::label($name);
            }
            foreach (self::phones($shop)->get(['d.id', 'd.condition', 'p.id as pid', 'p.name', 'p.sku']) as $p) {
                $to = $grades[self::fold($p->condition)] ?? null;
                if ($to === null || $to === $p->condition) continue;
                $before['phones'][(string) $p->condition][] = (int) $p->id;
                self::regrade($p, $to);
            }

            // ---- Sell: what the shop pays customers
            $target = config('ra_price_page.columns.sell');
            $moving = [];
            foreach ($target as $c) {
                $mine = $std->get($c['from']);
                if ($mine && in_array(self::fold($mine->name), array_map(self::fold(...), [$old[$c['from']]['name'], ...$old[$c['from']]['also']]), true)) $moving[$mine->id] = $c['name'];
            }
            // A name the shop already uses for prices of its own: leave every name alone, so two lists never mix.
            $taken = $rows->reject(fn ($r) => isset($moving[$r->id]))->pluck('name')->map(self::fold(...))->intersect(array_map(self::fold(...), $moving))->isNotEmpty();
            if ($taken) $moving = [];
            foreach ($moving as $id => $name) DB::table('ra_trade_conditions')->where('id', $id)->update(['name' => "\u{2060}$id", 'name_key' => self::hash("moving $shop $id")]);
            foreach ($moving as $id => $name) self::renameCondition($shop, (int) $id, $name);
            $sort = 0;
            foreach ($target as $c) {
                $id = $std->get($c['from'])->id ?? DB::table('ra_trade_conditions')->where('ra_shop_id', $shop)->where('name_key', self::hash($c['name']))->value('id');
                $id ??= DB::table('ra_trade_conditions')->insertGetId(['ra_shop_id' => $shop, 'standard' => $c['from'], 'name' => $c['name'], 'name_key' => self::hash($c['name']), 'active' => 1, 'scope_mode' => 'global',
                    'legacy_seeded' => 0, 'revision' => 1, 'bullets' => json_encode([$c['words']]), 'created_at' => now(), 'updated_at' => now()]);
                $row = DB::table('ra_trade_conditions')->where('id', $id)->first();
                if ($row->page_sort !== null) continue; // the shop's own list already gave this column
                // One the shop had switched off stays off; adding the column brings it back.
                if (!$row->active) continue;
                DB::table('ra_trade_conditions')->where('id', $id)->update(['page_sort' => ++$sort, 'scope_mode' => 'global'] + ($row->standard || $std->has($c['from']) ? [] : ['standard' => $c['from']]));
                DB::table('ra_trade_condition_scopes')->where('ra_shop_id', $shop)->where('trade_condition_id', $id)->delete();
            }
            DB::table('ra_price_page_shops')->insert(['ra_shop_id' => $shop, 'before' => json_encode($before), 'created_at' => now(), 'updated_at' => now()]);
            // The Google copy of the old list is written again with the new names, not read.
            if (Schema::hasTable('ra_google_drive_connections'))
                foreach (DB::table('ra_google_drive_connections')->where('ra_shop_id', $shop)->get(['id', 'exported']) as $g) {
                    $x = json_decode((string) $g->exported, true) ?: [];
                    if (isset($x['devices'])) DB::table('ra_google_drive_connections')->where('id', $g->id)->update(['exported' => json_encode(['rewrite_devices' => true] + $x)]);
                }
        }, 3);
    }

    private static function phones(int $shop)
    {
        return DB::table('ra_catalog_product_details as d')->join('ra_products as p', 'p.id', '=', 'd.product_id')->where('d.ra_shop_id', $shop)->where('p.ra_shop_id', $shop)->where('d.channel', 'buy')->orderBy('d.id');
    }

    /** A phone's grade, and its name where the price sheet wrote it. A name the shop typed stays. */
    private static function regrade(object $p, string $to): void
    {
        DB::table('ra_catalog_product_details')->where('id', $p->id)->update(['condition' => $to, 'updated_at' => now()]);
        if (str_starts_with($p->sku, 'DEV-') && str_ends_with($p->name, ' '.$p->condition))
            DB::table('ra_products')->where('id', $p->pid)->update(['name' => mb_substr(mb_substr($p->name, 0, -mb_strlen($p->condition)).$to, 0, 180), 'updated_at' => now()]);
    }

    private static function renameCondition(int $shop, int $id, string $name): void
    {
        DB::table('ra_trade_conditions')->where('ra_shop_id', $shop)->where('id', $id)->update(['name' => $name, 'name_key' => self::hash($name), 'legacy_seeded' => 0, 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
        DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->where('trade_condition_id', $id)->update(['condition' => $name, 'updated_at' => now()]);
    }

    // ---------------------------------------------------------------- changing the columns

    public static function find(int $shop, string $key): array
    {
        return ['key' => $key] + (self::columns($shop)[$key] ?? self::reject('That column is not on the page any more. Refresh the page.'));
    }

    private static function name(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 40 || preg_match('/[\p{Cc}\p{Cf}]/u', $name)) self::reject('Write a name of up to 40 letters.');
        return $name;
    }

    public static function rename(int $shop, int $user, string $key, string $name): void
    {
        $name = self::name($name);
        DB::transaction(function () use ($shop, $user, $key, $name) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $c = self::find($shop, $key);
            if ($c['name'] === $name) return;
            $table = self::SIDES[$c['side']];
            if (DB::table($table)->where('ra_shop_id', $shop)->where('id', '<>', $c['id'])->where('name_key', self::hash($name))->exists()) self::reject("You already have one called $name.");
            if ($c['side'] === 'sell') self::renameCondition($shop, $c['id'], $name);
            else {
                if (self::phones($shop)->whereRaw('LOWER(TRIM(d.`condition`)) = ?', [self::fold(self::label($name))])->exists() && self::fold(self::label($name)) !== self::fold($c['label']))
                    self::reject("Some of your phones are already called $name. Add it as a new column instead.");
                $was = array_map(self::fold(...), [$c['name'], $c['label']]);
                DB::table($table)->where('id', $c['id'])->update(['name' => $name, 'name_key' => self::hash($name), 'updated_at' => now()]);
                foreach (self::phones($shop)->whereIn(DB::raw('LOWER(TRIM(d.`condition`))'), array_unique($was))->get(['d.id', 'd.condition', 'p.id as pid', 'p.name', 'p.sku']) as $p) self::regrade($p, self::label($name));
            }
            self::audit($shop, $user, 'price_page.column_renamed', ['side' => $c['side'], 'from' => $c['name'], 'to' => $name]);
        }, 3);
    }

    /** A new column, or one taken off earlier: that one comes back with its prices. */
    public static function add(int $shop, int $user, string $side, string $name): string
    {
        $name = self::name($name);
        return DB::transaction(function () use ($shop, $user, $side, $name) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $table = self::SIDES[$side];
            $mine = fn () => DB::table($table)->where('ra_shop_id', $shop);
            $sort = (int) $mine()->max('page_sort') + 1;
            if ($sort > 20) self::reject('Twenty columns is the most this page can show.');
            $old = $mine()->where('name_key', self::hash($name))->first();
            if ($old && $old->page_sort !== null) self::reject("You already have one called $name.");
            // Suggested prices are known for these names, so a "Brand new" column gets them too.
            $std = null;
            foreach (config('ra_device_sheet.conditions') as $k => $c) if (in_array(self::fold($name), array_map(self::fold(...), [$c['name'], ...$c['also']]), true)) $std = $k;
            if ($std && $mine()->where('standard', $std)->when($old, fn ($q) => $q->where('id', '<>', $old->id))->exists()) $std = null;
            if ($old) {
                $id = $old->id;
                $mine()->where('id', $id)->update(['page_sort' => $sort, 'updated_at' => now()] + ($old->standard ? [] : ['standard' => $std]) + ($side === 'sell' ? ['active' => 1, 'scope_mode' => 'global', 'legacy_seeded' => 0, 'revision' => DB::raw('revision + 1')] : []));
                if ($side === 'sell') DB::table('ra_trade_condition_scopes')->where('ra_shop_id', $shop)->where('trade_condition_id', $id)->delete();
            } else $id = $mine()->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'name_key' => self::hash($name), 'standard' => $std, 'page_sort' => $sort, 'created_at' => now(), 'updated_at' => now()]
                + ($side === 'sell' ? ['active' => 1, 'scope_mode' => 'global', 'legacy_seeded' => 0, 'revision' => 1, 'bullets' => '[]'] : []));
            self::audit($shop, $user, 'price_page.column_added', ['side' => $side, 'name' => $name]);
            return $side[0].$id;
        }, 3);
    }

    /** How many prices a column holds, so the shop can be asked before it goes. */
    public static function count(int $shop, array $c): int
    {
        return $c['side'] === 'sell'
            ? DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->where('trade_condition_id', $c['id'])->whereNull('junked_at')->count()
            : self::phones($shop)->where('p.is_active', 1)->whereIn(DB::raw('LOWER(TRIM(d.`condition`))'), array_unique([self::fold($c['name']), self::fold($c['label'])]))->count();
    }

    /** Off the page. Its prices are kept, and come back if the column is added again. Sell offers under it leave the website. */
    public static function remove(int $shop, int $user, string $key): void
    {
        DB::transaction(function () use ($shop, $user, $key) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $c = self::find($shop, $key);
            if (count(self::columns($shop, $c['side'])) < 2) self::reject('Keep at least one.');
            DB::table(self::SIDES[$c['side']])->where('ra_shop_id', $shop)->where('id', $c['id'])->update(['page_sort' => null, 'updated_at' => now()] + ($c['side'] === 'sell' ? ['active' => 0, 'revision' => DB::raw('revision + 1')] : []));
            foreach (DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', $c['side'])->get(['id', 'cell']) as $d)
                if ((json_decode($d->cell, true)['key'] ?? '') === $key) DB::table('ra_price_changes')->where('id', $d->id)->delete();
            self::audit($shop, $user, 'price_page.column_removed', ['side' => $c['side'], 'name' => $c['name']]);
        }, 3);
    }

    // ---------------------------------------------------------------- what customers read

    /** The words for each column, for one device type and brand: the brand's own, else the type's, else the usual ones. */
    public static function words(int $shop, string $side, int $type = 0, int $brand = 0): array
    {
        $out = [];
        $own = DB::table('ra_grade_words')->where('ra_shop_id', $shop)->where('side', $side)->where('device_type_id', $type)->whereIn('device_brand_id', [0, $brand])->orderBy('device_brand_id')->pluck('words', 'grade_id');
        foreach (self::columns($shop, $side) as $key => $c) $out[$key] = $own[$c['id']] ?? implode("\n", $c['lines']);
        return $out;
    }

    /** @param array<string, string> $words by column key. Type 0 = the usual words, for everything without its own. */
    public static function saveWords(int $shop, int $user, string $side, int $type, int $brand, array $words): void
    {
        if ($type && !DB::table('ra_device_types')->where('ra_shop_id', $shop)->where('id', $type)->exists()) self::reject('Choose a device type.', 'type');
        if ($brand && !DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('device_type_id', $type)->where('id', $brand)->exists()) self::reject('Choose a brand of this device type.', 'brand');
        DB::transaction(function () use ($shop, $user, $side, $type, $brand, $words) {
            $usual = self::words($shop, $side, $brand ? $type : 0);
            foreach (self::columns($shop, $side) as $key => $c) {
                if (!is_string($words[$key] ?? null)) continue;
                $w = trim(preg_replace('/[^\S\n]+/u', ' ', $words[$key]) ?? '');
                if (mb_strlen($w) > 500 || preg_match('/[^\P{Cc}\n]|\p{Cf}/u', $w)) self::reject('Use up to 500 letters for '.$c['name'].'.', 'words');
                $at = ['ra_shop_id' => $shop, 'side' => $side, 'grade_id' => $c['id'], 'device_type_id' => $type, 'device_brand_id' => $brand];
                if (!$type) {
                    $lines = array_values(array_filter(array_map('trim', explode("\n", $w)), fn ($l) => $l !== ''));
                    DB::table(self::SIDES[$side])->where('ra_shop_id', $shop)->where('id', $c['id'])->update(($side === 'sell' ? ['bullets' => json_encode($lines), 'revision' => DB::raw('revision + 1')] : ['words' => $w]) + ['updated_at' => now()]);
                } elseif ($w === $usual[$key]) DB::table('ra_grade_words')->where($at)->delete();
                else DB::table('ra_grade_words')->updateOrInsert($at, ['words' => $w, 'updated_at' => now()]);
            }
            self::audit($shop, $user, 'price_page.words', ['side' => $side, 'type' => $type, 'brand' => $brand]);
        }, 3);
    }

    /** Words set for a type or a brand, for the website: ["type:brand:grade" => words]. */
    public static function ownWords(int $shop, string $side): array
    {
        if (!self::split($shop)) return [];
        return DB::table('ra_grade_words')->where('ra_shop_id', $shop)->where('side', $side)->get()->mapWithKeys(fn ($w) => ["$w->device_type_id:$w->device_brand_id:$w->grade_id" => $w->words])->all();
    }

    public static function audit(int $shop, int $user, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
