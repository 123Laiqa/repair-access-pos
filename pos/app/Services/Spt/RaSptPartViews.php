<?php

namespace App\Services\Spt;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Part views (owner, 29 Dec 2026): how often each part's details were opened on SPT's own website. The website sends only
 * the part's SKU; this adds one to that part's number for the day. No visitor, address, cookie or sign-in is kept.
 * SPT's existing app is not counted: what it asks for cannot be told apart by part.
 */
class RaSptPartViews
{
    public const SORTS = ['most' => 'Most viewed first', 'least' => 'Least viewed first', 'name' => 'Name'];
    private const LIST = 'spt/website-parts.json';
    private const ORIGINS = ['https://sptmanchester.co.uk', 'https://www.sptmanchester.co.uk'];

    public static function available(): bool
    {
        return (bool) config('ra_spt.part_views') && Schema::hasTable('ra_spt_part_views');
    }

    /** Only calls from SPT's own website count, and only for a part SPT sells. */
    public function record(string $sku, ?string $origin): bool
    {
        $shop = RaSptWebsite::shop();
        $sku = trim($sku);
        if (!$shop || !self::available() || !RaSptDashboard::enabled() || !in_array($origin, self::ORIGINS, true) || $sku === '' || mb_strlen($sku) > 60) return false;
        $part = $this->parts()[mb_strtoupper($sku)] ?? null;
        if (!$part) return false;
        DB::table('ra_spt_part_views')->upsert([['ra_shop_id' => $shop, 'day' => self::today(), 'views' => 1] + $part],
            ['ra_shop_id', 'day', 'part_id'], ['views' => DB::raw('ra_spt_part_views.views + 1')]);
        return true;
    }

    /** The parts SPT sells, by SKU, as last fetched. Counting a view never waits for SPT's own server. */
    private function parts(): array
    {
        return (array) json_decode((string) Storage::disk('local')->get(self::LIST), true);
    }

    /** Fetches SPT's public website list again (every half hour). When SPT does not answer, the last good list stays. */
    public function refresh(): int
    {
        if (!self::available() || !RaSptDashboard::enabled() || !RaSptWebsite::shop()) return 0;
        $got = [];
        try {
            foreach (['products', 'accessories'] as $list) {
                foreach ((array) Http::acceptJson()->timeout(60)->withOptions(['allow_redirects' => false])->get(rtrim((string) config('ra_spt.base_url'), '/')."/website/catalog/$list")->throw()->json('data') as $x) {
                    $id = (string) ($x['_id'] ?? ''); $sku = trim((string) ($x['sku'] ?? ''));
                    if (!preg_match('/^[a-f0-9]{24}$/', $id) || $sku === '') continue;
                    $n = fn ($v, int $max) => mb_substr(trim((string) (is_array($v) ? ($v['name'] ?? '') : $v)), 0, $max);
                    $got[mb_strtoupper($sku)] = ['part_id' => $id, 'sku' => mb_substr($sku, 0, 60), 'name' => $n($x['name'] ?? '', 190), 'model' => $n($x['model'] ?? '', 120),
                        'category' => $list === 'accessories' ? 'Accessories' : $n($x['category'] ?? '', 60), 'brand' => $n($x['brand'] ?? '', 80)];
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('SPT part list not fetched', ['reason' => class_basename($e)]);
            return 0;
        }
        if ($got) Storage::disk('local')->put(self::LIST, json_encode($got, JSON_INVALID_UTF8_SUBSTITUTE));
        return count($got);
    }

    public static function today(): string
    {
        return now('Europe/London')->toDateString();
    }

    /** Everything the page shows, for the dates and choices picked. */
    public function page(int $shop, array $in): array
    {
        $day = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
        $to = min($day($in['to'] ?? null) ?? self::today(), self::today());
        $from = $day($in['from'] ?? null) ?? now('Europe/London')->parse($to)->subDays(29)->toDateString();
        if ($from > $to) $from = $to;
        $sort = isset(self::SORTS[$in['sort'] ?? '']) ? $in['sort'] : 'most';
        $rows = RaSptDashboard::practice($shop) ? $this->sample() : DB::table('ra_spt_part_views')->where('ra_shop_id', $shop)->whereBetween('day', [$from, $to])->orderBy('day')->get()
            ->groupBy('part_id')->map(fn ($d) => ['name' => $d->last()->name, 'model' => $d->last()->model, 'sku' => $d->last()->sku, 'category' => $d->last()->category, 'brand' => $d->last()->brand, 'views' => (int) $d->sum('views')])->values();
        // Many of SPT's parts share a name ("OLED With Frame"), so the phone model is put in front unless the name has it.
        $rows = $rows->map(fn ($r) => ['title' => $r['model'] !== '' && !str_contains(mb_strtolower($r['name']), mb_strtolower($r['model'])) ? $r['model'].' '.$r['name'] : $r['name']] + $r);
        $all = ['categories' => $rows->pluck('category')->filter()->unique()->sort()->values()->all(), 'brands' => $rows->pluck('brand')->filter()->unique()->sort()->values()->all()];
        $most = fn ($a, $b) => [$b['views'], $a['title']] <=> [$a['views'], $b['title']];
        $total = (int) $rows->sum('views'); $top = $rows->sort($most)->first();
        $words = array_filter(preg_split('/\s+/', mb_strtolower(trim(is_string($in['q'] ?? null) ? $in['q'] : ''))));
        $shown = $rows->filter(fn ($r) => (($in['category'] ?? '') === '' || $r['category'] === $in['category']) && (($in['brand'] ?? '') === '' || $r['brand'] === $in['brand'])
            && collect($words)->every(fn ($w) => str_contains(mb_strtolower($r['title'].' '.$r['sku'].' '.$r['brand']), $w)))
            ->sort(['most' => $most, 'least' => fn ($a, $b) => [$a['views'], $a['title']] <=> [$b['views'], $b['title']], 'name' => fn ($a, $b) => strnatcasecmp($a['title'], $b['title'])][$sort])->values();
        $per = 25; $n = max(1, min((int) ($in['page'] ?? 1), (int) max(1, ceil($shown->count() / $per))));
        return $all + ['from' => $from, 'to' => $to, 'sort' => $sort, 'total' => $total, 'top' => $top, 'max' => max(1, (int) $shown->max('views')),
            'days' => (int) round(now()->parse($from)->diffInDays(now()->parse($to))) + 1,
            'since' => RaSptDashboard::practice($shop) ? null : DB::table('ra_spt_part_views')->where('ra_shop_id', $shop)->min('day'),
            'rows' => new LengthAwarePaginator($shown->forPage($n, $per)->values(), $shown->count(), $per, $n)];
    }

    /** The practice copy's made-up numbers. */
    private function sample(): \Illuminate\Support\Collection
    {
        return collect(RaSptSample::start()['products'])->map(fn ($p, $i) => ['name' => $p['name'], 'model' => $p['model']['name'], 'sku' => $p['sku'], 'category' => $p['category'], 'brand' => $p['brand']['name'], 'views' => 300 - 19 * $i]);
    }
}
