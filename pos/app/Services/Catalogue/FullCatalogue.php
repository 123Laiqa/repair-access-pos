<?php

namespace App\Services\Catalogue;

use Illuminate\Support\Facades\DB;

/**
 * Loads the full device list into the Super Admin catalogue, where shops choose from it. It only adds what is missing,
 * fills an empty year, and publishes the entries on the list. It never renames, moves or removes an entry, and never
 * touches a shop's own devices or prices. The live catalogue was filled from another list with its own spelling ("13R"
 * under OnePlus, "Galaxy J5 2017", "9320 Curve"), so a model is looked for under every spelling before it is added.
 */
final class FullCatalogue
{
    /** Where the live catalogue keeps a brand of the list under other names. */
    private const KEPT_AS = ['Xiaomi Redmi' => ['Xiaomi', 'Redmi', 'POCO'], 'Amazon Fire Tablets' => ['Amazon']];

    /** The same device under a name no rule can find. */
    private const SAME = [
        'Galaxy S3' => 'Galaxy S III', 'Galaxy S5 Neo' => 'Galaxy S5 Neo G903F', 'Galaxy A9 (2018)' => 'Galaxy A9', 'Galaxy A6+ (2018)' => 'Galaxy A6+', 'Galaxy A6 (2018)' => 'Galaxy A6',
        'Zenfone 5Z' => 'ZenFone 5Z ZS620KL', 'One M7' => 'One', 'Fairphone 6' => 'Fairphone (Gen. 6)', 'Galaxy Tab A7 10.4' => 'Galaxy Tab A7', 'Galaxy Tab A 10.5 (2018)' => 'Galaxy Tab A 10.5', 'Galaxy Tab 3 10.1' => 'Galaxy Tab 3 10.1-inch 3G',
        'MatePad Pro 11' => 'MatePad Pro 11-inch', 'MediaPad M5 10.8' => 'MediaPad M5', 'MediaPad T5 10' => 'MediaPad T5', 'MediaPad M3 8.4' => 'MediaPad M3', 'Fire 7 (2015)' => 'Fire (2015, 5th Gen)', 'Fire Max 11' => 'Fire Max 11 (2023, 13th Gen)',
        'Surface Pro 12-inch' => 'Surface Pro 12-inch (1st Edition)', 'Surface Pro 11' => 'Surface Pro 11 OLED', 'Surface Pro 10' => 'Surface Pro 10 for Business',
        'iPad Pro 11-inch (1st generation)' => 'iPad Pro 11-inch', 'iPad Pro 12.9-inch (1st generation)' => 'iPad Pro (12.9-inch)', 'iPad Air (1st generation)' => 'iPad Air', 'iPad mini (1st generation)' => 'iPad mini',
    ];

    private array $nodes = [];   // parent id => [kind => [folded name => row]]
    private array $log = ['created' => [], 'published' => [], 'years' => []];

    /** @return array<string, array<string, array<string, ?int>>> type => brand => model => year */
    public static function list(): array
    {
        $out = [];
        foreach (require database_path('data/ra_full_catalogue.php') as $type => $brands) foreach ($brands as $brand => $models) foreach (explode(',', $models) as $m) {
            preg_match('/^(.+?)(?::(20\d\d))?$/', trim($m), $x);
            $out[$type][$brand][$x[1]] = isset($x[2]) ? (int) $x[2] : null;
        }

        return $out;
    }

    /** @return array{created: list<int>, published: list<int>, years: list<int>} the ids changed, so a load can be undone */
    public function load(): array
    {
        return DB::transaction(function () {
            foreach (DB::table('ra_master_catalogue')->orderBy('id')->lockForUpdate()->get(['id', 'parent_id', 'kind', 'name', 'published', 'release_year', 'sort_order']) as $n)
                $this->nodes[(int) $n->parent_id][$n->kind][self::fold($n->name)] ??= $n;
            $t = 0;
            foreach (self::list() as $type => $brands) {
                $typeId = $this->node([0], 'type', $type, ++$t);
                foreach ($brands as $brand => $models) {
                    $kept = array_values(array_filter(self::KEPT_AS[$brand] ?? [], fn ($b) => isset($this->nodes[$typeId]['brand'][self::fold($b)])));
                    $kept && !isset($this->nodes[$typeId]['brand'][self::fold($brand)]) ? $this->models($typeId, $kept, $models) : $this->models($typeId, [$brand], $models);
                }
            }
            foreach (array_chunk($this->log['published'], 500) as $some) DB::table('ra_master_catalogue')->whereIn('id', $some)->update(['published' => true]);

            return $this->log;
        });
    }

    /** One brand of the list, kept under one brand of the catalogue or, for Xiaomi and Redmi, under a few. */
    private function models(int $typeId, array $brands, array $models): void
    {
        $have = $places = []; $all = 0; $named = 0;
        foreach ($brands as $brand) {
            $id = $this->node([$typeId], 'brand', $brand, 100); $places[$brand] = $id;
            // A model already sorted into a series stays there.
            foreach ([$id, ...array_map(fn ($s) => (int) $s->id, array_values($this->nodes[$id]['series'] ?? []))] as $p) foreach ($this->nodes[$p]['model'] ?? [] as $n) {
                $all++; $named += (int) str_starts_with(mb_strtolower($n->name), mb_strtolower($brand).' ');
                foreach (self::spellings($brand, $n->name) as $rough => $key) $have[$rough][$key] ??= $n;
            }
        }
        // A catalogue with a long list of its own keeps its order and its way of writing names.
        $long = $all >= 20; $bare = $long && $named * 2 < $all; $sort = 100;
        foreach ($models as $model => $year) {
            $brand = count($brands) > 1 ? (collect($brands)->first(fn ($b) => str_starts_with($model, "$b ")) ?? $brands[0]) : $brands[0];
            $sort += $long ? 0 : 1; $found = null; $exact = false;
            foreach (array_filter([$model, self::SAME[$model] ?? null]) as $name) foreach (self::spellings($brand, $name) as $rough => $key) if ($found ??= $have[$rough][$key] ?? null) { $exact = $exact || $rough === 'same'; break 2; }
            if (!$found) {
                $name = $bare && str_starts_with(mb_strtolower($model), mb_strtolower($brand).' ') ? mb_substr($model, mb_strlen($brand) + 1) : $model;
                $this->node([$places[$brand]], 'model', $name, $sort, $year);
                continue;
            }
            $set = $year && $exact && !$found->release_year ? ['release_year' => $year] : [];
            if ($set) { $found->release_year = $year; $this->log['years'][] = (int) $found->id; }
            if (!$long && (int) $found->sort_order <= 100) $set['sort_order'] = $sort;   // the list starts at 101
            if ($set) DB::table('ra_master_catalogue')->where('id', $found->id)->update($set);
            if ($long) $sort = (int) $found->sort_order;   // the next missing model goes beside this one
            $this->show($found, $places);
        }
    }

    private function show(object $n, array $places): void
    {
        if (!$n->published && !in_array((int) $n->id, $this->log['published'], true)) $this->log['published'][] = (int) $n->id;
        // A model inside a hidden series would stay hidden, so its series is shown too.
        foreach ($places as $p) foreach ($this->nodes[$p]['series'] ?? [] as $s) if ((int) $s->id === (int) $n->parent_id && !$s->published && !in_array((int) $s->id, $this->log['published'], true)) $this->log['published'][] = (int) $s->id;
    }

    private function node(array $parents, string $kind, string $name, int $sort, ?int $year = null): int
    {
        $key = self::fold($name);
        if ($n = $this->nodes[$parents[0]][$kind][$key] ?? null) { $this->show($n, []); return (int) $n->id; }
        $row = ['parent_id' => $parents[0], 'kind' => $kind, 'name' => $name, 'sort_order' => $sort, 'published' => true] + ($year ? ['release_year' => $year] : []);
        $id = (int) DB::table('ra_master_catalogue')->insertGetId($row);
        $this->nodes[$parents[0]][$kind][$key] = (object) ($row + ['id' => $id, 'release_year' => $year]);
        $this->log['created'][] = $id;

        return $id;
    }

    /** Takes back one load: entries it added go unless a shop uses them by now, entries it published are hidden again. */
    public function undo(array $log): array
    {
        return DB::transaction(function () use ($log) {
            $used = collect();
            foreach (['ra_device_types', 'ra_device_brands', 'ra_device_series', 'ra_catalog_devices'] as $t) $used = $used->concat(DB::table($t)->whereNotNull('master_id')->pluck('master_id'));
            $used = $used->map(fn ($x) => (int) $x)->flip(); $gone = 0; $kept = 0;
            foreach (array_reverse($log['created']) as $id) {
                if (isset($used[$id]) || DB::table('ra_master_catalogue')->where('parent_id', $id)->exists()) { $kept++; continue; }
                $gone += DB::table('ra_master_catalogue')->where('id', $id)->delete();
            }
            foreach (array_chunk(array_diff($log['published'], $used->keys()->all()), 500) as $some) DB::table('ra_master_catalogue')->whereIn('id', $some)->update(['published' => false]);

            return ['removed' => $gone, 'kept' => $kept];
        });
    }

    /** "Galaxy S24 +" and "galaxy s24+" are one phone; "A17" and "A17 5G" are two. */
    private static function fold(string $name): string
    {
        return preg_replace('/[^a-z0-9+]/', '', str_replace(['plus'], ['+'], mb_strtolower($name)));
    }

    /** The ways one model may be written: exactly, without the brand and the network, and with its words in any order. */
    private static function spellings(string $brand, string $name): array
    {
        $n = mb_strtolower($name);
        foreach ([$brand, 'xiaomi', 'redmi', 'poco'] as $b) $n = preg_replace('/^'.preg_quote(mb_strtolower($b), '/').'\s+/', '', $n);
        $same = self::fold($n);
        $n = preg_replace(['/\b(5g|4g|lte|global|wi-?fi)\b/', '/(20\d\d), \d+(?:st|nd|rd|th) gen\b/', '/\b(\d+)(?:st|nd|rd|th) gen(?:eration)?\b/'], ['', '$1', 'gen$1'], $n);
        $words = preg_split('/[^a-z0-9.]+/', str_replace('+', ' plus', $n), -1, PREG_SPLIT_NO_EMPTY); sort($words);

        return array_filter(['same' => $same, 'plain' => self::fold($n), 'words' => implode(' ', $words)], fn ($k) => $k !== '');
    }
}
