<?php

namespace App\Services\Prices;

use App\Services\Prices\{RaAccessorySuggest as Suggest, RaPriceAccessories as A};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Find accessories (27 Dec 2026): our catalogue with a tick for what the shop sells. A ticked one has its place on the shop's Accessories
 * page. Unticking takes it off the page, and off the website at the next Go live. The product, its price and its stock are kept.
 */
final class RaFindAccessories
{
    public static function ready(): bool
    {
        return Schema::hasTable('ra_accessory_picks');
    }

    /** @return array<string, array{k: string, cat: string, sub: string, goes: string, n: string, row: string, common: bool}> */
    public static function catalogue(bool $types = false): array
    {
        $out = [];
        if ($types) {
            foreach (RaAccessoryKinds::usual() as $cat => $u) {
                $put = function (string $sub, string $row, string $name, string $goes) use (&$out, $cat) { $k = "$cat|$sub|$row"; $out[$k] = ['k' => $k, 'cat' => $cat, 'sub' => $sub, 'goes' => $goes, 'n' => $name, 'row' => $row, 'common' => Suggest::common($sub ?: $cat, $cat)]; };
                if ($u['goes'] === 'model') { foreach ([...$u['start'], ...$u['more'], ...$u['tablet']] as $s) $put($s, '', $s, 'model'); continue; }
                foreach ($u['goes'] === 'plug' ? $u['start'] : [] as $s) if (in_array($f = RaAccessoryKinds::form($s), ['cable', 'power'], true)) foreach (RaAccessoryKinds::table($f)['rows'] as $row => $_) foreach (RaAccessoryKinds::table($f)['columns'] as $c => $n) $put($s, "$row|$c", RaAccessoryKinds::boxName($f, $row, $c, $n), $f);
                foreach (RaAccessoryKinds::items($cat) as $s => $items) foreach ($items as $i) $put($s, $i, $i, 'any');
            }
            return $out;
        }
        foreach (config('ra_price_page.accessories') as [$cat, $goes, $subs]) {
            $put = function (string $sub, string $row, string $name) use (&$out, $cat, $goes) {
                $k = "$cat|$sub|$row";
                $out[$k] = ['k' => $k, 'cat' => $cat, 'sub' => $sub, 'goes' => $goes, 'n' => $name, 'row' => $row, 'common' => Suggest::common($sub ?: $cat, $cat)];
            };
            if ($goes === 'model') foreach ($subs as $s) $put($s, '', $s);
            elseif ($goes === 'plug') foreach ($subs as $s) foreach (array_keys(A::PLUGS) as $p) $put($s, $p, $p.' '.mb_strtolower($s));
            else foreach (config("ra_price_page.accessory_items.$cat", []) as $s => $items) foreach ($items as $i) $put($s, $i, $i);
        }
        return $out;
    }

    /** @return array<int, array<string, bool>> category id => row key => ticked */
    public static function picks(int $shop): array
    {
        $out = [];
        if (self::ready()) foreach (DB::table('ra_accessory_picks')->where('ra_shop_id', $shop)->get(['category_id', 'row_key', 'is_on']) as $p) $out[(int) $p->category_id][$p->row_key] = (bool) $p->is_on;
        return $out;
    }

    public static function rowKey(string $goes, string $row, bool $types = false): string
    {
        return $goes === 'any' ? mb_substr(Suggest::full($row, $types), 0, 120) : $row;
    }

    public static function on(array $picks, int $c, string $key): bool
    {
        return $picks[$c][$key] ?? $picks[$c]['*'] ?? true;
    }

    /** Not on the page: unticked, and nothing in it that customers can still see. */
    public static function gone(array $picks, int $c, string $key, array $items): bool
    {
        if (self::on($picks, $c, $key)) return false;
        foreach ($items as $x) if ($x['p'] && !$x['h']) return false;
        return true;
    }

    /** Takes what is unticked out of a table made by RaPriceAccessories::table, and columns with nothing left. */
    public static function trim(array $picks, array $columns, array $rows, array $items): array
    {
        if (!$picks) return [$columns, $rows];
        $left = [];
        foreach ($rows as $i => $r) {
            $rows[$i]['off'] = [];
            foreach ($columns as $c) {
                $id = $c['c'] ?? $c['id'];
                if (is_int($id) && self::gone($picks, $id, isset($c['f']) ? $r['k'].'|'.$c['id'] : $r['k'], array_intersect_key($items, array_flip($r['cells'][$c['id']] ?? [])))) $rows[$i]['off'][] = $c['id'];
                else $left[$c['id']] = true;
            }
        }
        return [$rows ? array_values(array_filter($columns, fn ($c) => isset($left[$c['id']]))) : $columns, $rows];
    }

    /** The same for a plain list, with a line for each ticked item that has no price yet. */
    public static function list(int $shop, array $picks, array $cats, array $some): array
    {
        if (!$picks) return $some;
        $have = []; $types = RaAccessoryKinds::on($shop);
        foreach ($some as $k => $x) {
            $key = self::rowKey('any', $x['n'] ?? $x['r'], $types); $c = (int) $x['c'];
            if (self::gone($picks, $c, $key, [$x])) unset($some[$k]); else $have[$c][$key] = true;
        }
        foreach (DB::table('ra_accessory_picks')->where('ra_shop_id', $shop)->whereIn('category_id', $cats)->where('is_on', 1)->whereNotNull('name')->orderBy('id')->get() as $p) if (!isset($have[$p->category_id][$p->row_key]))
            $some[A::draftKey(['c' => $p->category_id, 'r' => $p->name])] = ['draft' => true, 'c' => (int) $p->category_id, 'r' => $p->name, 'p' => null, 'lp' => null, 'q' => false, 'h' => false, 'ch' => false, 'ok' => false, 'new' => false, 'st' => false];
        return $some;
    }

    /** Where a catalogue entry lives in this shop: [column id or null, how that category goes]. */
    private static function place(array $cats, array $e): array
    {
        if (reset($cats)['types'] ?? false) {
            foreach ($cats as $c) if ($c['usual'] === $e['cat']) foreach ($e['sub'] !== '' ? $c['subs'] : [$c['id'] => $c['n']] as $id => $n) if ($e['sub'] === '' || RaAccessoryKinds::base($n) === RaAccessoryKinds::base($e['sub'])) return [(int) $id, A::goes($c, (int) $id)];
            return [null, $e['goes']];
        }
        $want = Suggest::base($e['sub'] ?: $e['cat']);
        foreach ($cats as $c) foreach ($e['sub'] !== '' ? $c['subs'] : [$c['id'] => $c['n']] as $id => $n) if (Suggest::base($n) === $want) return [(int) $id, $c['goes']];
        return [null, $e['goes']];
    }

    /** @param list<int> $models the models asked for: empty for every model */
    private static function ticked(array $e, ?int $c, string $goes, array $picks, array $models, array $have): bool
    {
        if ($c === null) return false;
        if ($goes === 'model') { foreach ($models as $m) if (!self::on($picks, $c, (string) $m)) return false; return $models ? true : ($picks[$c]['*'] ?? true); }
        if (in_array($goes, ['plug', 'cable', 'power'], true)) return self::on($picks, $c, $e['row']);
        if (isset($e['usual'])) return self::on($picks, $c, self::rowKey('any', $e['n'], true)); // a short list that is always there
        $key = self::rowKey('any', $e['n'], isset($e['types']));
        return $picks[$c][$key] ?? isset($have[$c][$key]);
    }

    /** The page: every accessory with its tick and suggested prices. @param Collection $models the ones asked for, empty for every model */
    public static function page(int $shop, Collection $models): array
    {
        $types = RaAccessoryKinds::on($shop); $cats = A::categories($shop); $picks = self::picks($shop); $ids = $models->pluck('id')->map(fn ($i) => (int) $i)->all();
        $have = [];
        foreach (A::items($shop) + A::drafts($shop) as $x) if ($x['c']) $have[$x['c']][self::rowKey('any', $x['n'] ?? $x['r'], $types)] = true;
        $one = count($ids) === 1 ? $models->first() : null; $lines = []; $out = [];
        $plug = $one ? self::plugOf($one) : null;
        $hidden = $types ? array_merge([], ...array_column($cats, 'off')) : []; $tab = $types && $one && $one->type === 'tablet';
        foreach (self::catalogue($types) as $k => $e) {
            // Tablets have their own types.
            if ($types && $one && $e['goes'] === 'model' && str_starts_with($e['sub'], 'Tablet ') !== $tab) continue;
            $needs = $e['goes'] === 'cable' ? RaAccessoryKinds::end(explode('|', $e['row'])[0]) : ($e['goes'] === 'plug' ? $e['row'] : ($e['goes'] === 'model' ? null : collect(array_keys(A::PLUGS))->first(fn ($p) => str_contains($e['n'], $p))));
            if ($one && $needs && ($plug ? $needs !== $plug : $needs === 'Lightning' && !preg_match('/apple|iphone|ipad/i', $one->brand.' '.$one->maker))) continue; // a charger that does not fit the chosen phone
            if ($e['goes'] === 'cable' || $e['goes'] === 'power') $lines[$k] = [RaAccessoryKinds::boxKey($e['goes'], ...explode('|', $e['row'])), null, null];
            elseif ($e['goes'] !== 'model') $lines[$k] = Suggest::line($e['goes'], $e['goes'] === 'plug' ? $e['sub'] : $e['n'], $e['row'], $types);
            elseif ($one) $lines[$k] = Suggest::line('model', $e['sub'], (string) $one->id, $types);
            if ($types) $e += ['types' => true] + ($e['goes'] === 'any' && (RaAccessoryKinds::usual()[$e['cat']]['goes'] ?? '') === 'plug' ? ['usual' => true] : []);
            [$c, $goes] = self::place($cats, $e);
            $out[$k] = ['k' => $k, 'n' => $e['n'], 'cat' => $e['cat'], 'sub' => $e['sub'], 'goes' => $e['goes'], 'common' => $e['common'], 'on' => !in_array($c, $hidden, true) && self::ticked($e, $c, $goes, $picks, $ids, $have), 'm' => null];
        }
        $m = Suggest::market($lines, $models, $types);
        foreach ($m as $k => $p) $out[$k]['m'] = $p;
        return array_values($out);
    }

    /** The plug of a phone, or null when its name does not settle it. Only Apple used Lightning; iPhones have had USB-C since the 15. */
    public static function plugOf(object $m): ?string
    {
        if (preg_match('/^iphone (\d{1,2})(?!\d)/i', $m->model, $n)) return (int) $n[1] >= 15 || preg_match('/^iphone 16e/i', $m->model) ? 'USB-C' : 'Lightning';
        return preg_match('/^iphone (se|x|air)/i', $m->model, $n) ? (strtolower($n[1]) === 'air' ? 'USB-C' : 'Lightning') : null;
    }

    /** @param array<string, bool> $ticks what changed: entry => ticked. @param list<int> $models the models it is for, empty for every model */
    public static function save(int $shop, int $user, array $ticks, array $models): array
    {
        $types = RaAccessoryKinds::on($shop); $all = self::catalogue($types);
        if (array_diff_key($ticks, $all)) throw ValidationException::withMessages(['items' => 'That list has changed. Refresh the page.']);
        return DB::transaction(function () use ($shop, $user, $ticks, $models, $all, $types) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $was = self::picks($shop); $cols = [];
            foreach ($ticks as $k => $on) {
                $e = $all[$k]; [$c, $goes] = self::place(A::categories($shop), $e);
                if ($c === null) { if (!$on) continue; [$c, $goes] = A::ensureColumn($shop, $e['cat'], $types ? RaAccessoryKinds::usual()[$e['cat']]['goes'] : $e['goes'], $e['sub']); }
                if ($types && $on) RaAccessoryTypes::show($shop, $c);
                $cols[$c] = $goes;
                $put = fn (string $row, ?string $name = null) => DB::table('ra_accessory_picks')->updateOrInsert(['ra_shop_id' => $shop, 'category_id' => $c, 'row_key' => $row], ['name' => $name, 'is_on' => $on, 'user_id' => $user, 'updated_at' => now(), 'created_at' => now()]);
                if ($goes === 'model' && $models) foreach ($models as $m) $put((string) $m);
                elseif ($goes === 'model') { DB::table('ra_accessory_picks')->where('ra_shop_id', $shop)->where('category_id', $c)->delete(); $put('*'); }
                elseif ($goes !== 'any') $put($e['row'] ?: '*');
                else $put(self::rowKey('any', $e['n'], $types), $e['n']);
            }
            [$hidden, $shown] = self::follow($shop, $user, $cols, $was, self::picks($shop));
            RaPriceGrades::audit($shop, $user, 'price_page.accessories_picked', ['on' => count(array_filter($ticks)), 'off' => count($ticks) - count(array_filter($ticks)), 'hidden' => $hidden, 'shown' => $shown]);
            return ['hidden' => $hidden, 'shown' => $shown];
        }, 3);
    }

    /** What is unticked everywhere it fits is hidden, waiting for Go live like any change; ticked again, it is shown again. Nothing is deleted. */
    private static function follow(int $shop, int $user, array $cols, array $was, array $now): array
    {
        $n = [0, 0]; $types = RaAccessoryKinds::on($shop);
        foreach (A::items($shop) + A::drafts($shop) as $k => $x) {
            if (!$x['p'] || !isset($cols[$c = (int) $x['c']])) continue;
            $keys = match (true) { $cols[$c] === 'any' => [self::rowKey('any', $x['n'] ?? $x['r'], $types)], $cols[$c] === 'cable', $cols[$c] === 'power' => in_array(null, $at = RaAccessoryTypes::place($cols[$c], $x), true) ? [] : [implode('|', $at)], isset($x['draft']) => [(string) $x['r']], $cols[$c] === 'model' => array_map('strval', $x['models']), default => [(string) $x['plug']] };
            if (!$keys) continue;
            $on = fn (array $p) => (bool) array_filter($keys, fn ($r) => self::on($p, $c, $r));
            $at = isset($x['draft']) ? ['c' => $c, 'r' => $x['r']] : ['ids' => [$k]];
            if (!$on($now) && $on($was) && !$x['h']) { A::change($shop, $user, $at, ['hidden' => true]); $n[0]++; }
            if ($on($now) && !$on($was) && $x['h']) { A::change($shop, $user, $at, ['hidden' => false]); $n[1]++; }
        }
        return $n;
    }
}
