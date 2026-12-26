<?php

namespace App\Services\Catalogue;

use Illuminate\Support\Facades\DB;

/**
 * Loads the full device list into the Super Admin catalogue, where shops choose from it. It only adds what is missing,
 * fills an empty year, and publishes the entries on the list. It never renames, moves or removes an entry, and never
 * touches a shop's own devices or prices.
 */
final class FullCatalogue
{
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
                    $brandId = $this->node([$typeId], 'brand', $brand, 100);
                    // A model already sorted into a series stays there.
                    $places = array_merge([$brandId], array_map(fn ($s) => (int) $s->id, array_values($this->nodes[$brandId]['series'] ?? [])));
                    $i = 100;
                    foreach ($models as $model => $year) $this->node($places, 'model', $model, ++$i, $year);
                }
            }
            foreach (array_chunk($this->log['published'], 500) as $some) DB::table('ra_master_catalogue')->whereIn('id', $some)->update(['published' => true]);

            return $this->log;
        });
    }

    private function node(array $parents, string $kind, string $name, int $sort, ?int $year = null): int
    {
        $key = self::fold($name);
        foreach ($parents as $p) {
            if (!($n = $this->nodes[$p][$kind][$key] ?? null)) continue;
            $set = [];
            if ($year && !$n->release_year) { $set['release_year'] = $year; $this->log['years'][] = (int) $n->id; }
            if ($kind === 'model' && (int) $n->sort_order <= 100) $set['sort_order'] = $sort;   // the list starts at 101
            if ($set) DB::table('ra_master_catalogue')->where('id', $n->id)->update($set);
            if (!$n->published) $this->log['published'][] = (int) $n->id;
            // A model inside a hidden series would stay hidden, so its series is shown too.
            if ($p !== $parents[0]) foreach ($this->nodes[$parents[0]]['series'] ?? [] as $s) if ((int) $s->id === $p && !$s->published && !in_array($p, $this->log['published'], true)) $this->log['published'][] = $p;

            return (int) $n->id;
        }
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
}
