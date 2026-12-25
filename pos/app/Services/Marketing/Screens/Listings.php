<?php

namespace App\Services\Marketing\Screens;

use App\Services\RaSeoListings;
use Illuminate\Support\Facades\DB;

/**
 * Business listings: a table of places, then one place at a time. The shop lists itself by hand and says what happened. The POS never
 * opens, reads or fills in a site, so a place nobody has answered for reads "Not checked yet", never "not listed".
 */
final class Listings
{
    /** What the shop says => how it is kept, the same words the older Listings page uses. */
    public const SAY = ['done' => 'submitted', 'there' => 'live', 'skip' => 'declined', 'wrong' => 'needs_fix'];

    public static function town(object $branch): string
    {
        return trim((string) ($branch->city ?? ''));
    }

    /** @return array<string, array<string, string>> */
    public static function sites(string $tab, object $branch): array
    {
        return (array) config($tab === 'local' ? 'ra_listing_sites.local.'.mb_strtolower(str_replace('.', '', self::town($branch))) : 'ra_listing_sites.national');
    }

    /** Every place in this tab with how it stands: to correct, not checked, marked done, skipped, listed. */
    public static function rows(int $shop, object $branch, string $tab, string $sort = '')
    {
        $saved = DB::table('ra_seo_listings')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('kind', 'directory')->orderBy('id')->get()->keyBy(fn ($r) => mb_strtolower($r->name));
        $nap = RaSeoListings::nap((string) DB::table('ra_shops')->where('id', $shop)->value('name'), $branch); $i = 0;
        $rows = collect(self::sites($tab, $branch))->map(function ($s, $key) use ($saved, $nap, &$i) {
            $row = $saved[mb_strtolower($s['saved'] ?? $s['name'])] ?? null; $wrong = $row ? self::wrong($nap, $row) : [];
            [$at, $tone, $text, $button] = match (true) {
                $row && ($row->status === 'needs_fix' || ($row->status === 'live' && $wrong)) => [0, 'fix', 'Yes, with '.($wrong ? 'an old '.implode(' and ', array_keys($wrong)) : 'something wrong'), 'Correct it'],
                !$row || $row->status === 'todo' => [1, 'new', 'Not checked yet', $s['button'] ?? 'Start listing'],
                $row->status === 'submitted' => [2, 'done', 'You marked it done', 'View'],
                $row->status === 'declined' => [3, 'skip', 'Skipped', 'View'],
                default => [4, 'yes', 'Yes', 'View'],
            };
            return (object) ($s + ['tip' => null, 'cost' => '', 'key' => (string) $key, 'row' => $row, 'at' => $at, 'tone' => $tone, 'text' => $text, 'action' => $button, 'wrong' => $wrong, 'place' => $i++]);
        })->values();
        return match ($sort) {
            'name' => $rows->sortBy(fn ($r) => mb_strtolower($r->name))->values(),
            'listed' => $rows->sortBy([['at', 'desc'], ['place', 'asc']])->values(),
            default => $rows->sortBy([['at', 'asc'], ['place', 'asc']])->values(),
        };
    }

    /** One place, and the next one still waiting: down the list as written, then from the top; null when nothing is left. @return array{0:\Illuminate\Support\Collection, 1:object, 2:?object} */
    public static function walk(int $shop, object $branch, string $tab, string $key): array
    {
        $rows = self::rows($shop, $branch, $tab)->sortBy('place')->values(); $one = $rows->firstWhere('key', $key); abort_unless($one, 404);
        $left = $rows->filter(fn ($r) => $r->at <= 1 && $r !== $one);
        return [$rows, $one, $left->first(fn ($r) => $r->place > $one->place) ?? $left->first()];
    }

    /** Only details somebody wrote down as shown there, and that differ: ['phone number' => [there, ours]]. */
    public static function wrong(array $nap, object $row): array
    {
        $say = implode(' ', RaSeoListings::compare($nap, $row)); $out = [];
        foreach (['Name' => ['name', 'listed_name', 'shop'], 'Address' => ['address', 'listed_address', 'address'], 'Postcode' => ['postcode', 'listed_postcode', 'postcode'], 'Phone' => ['phone number', 'listed_phone', 'phone']] as $w => [$label, $col, $ours])
            if (str_contains($say, "$w differs")) $out[$label] = [(string) $row->$col, (string) $nap[$ours]];
        return $out;
    }

    /** What to copy into the site's own form. */
    public static function details(int $shop, object $branch, array $hosts): array
    {
        $nap = RaSeoListings::nap((string) DB::table('ra_shops')->where('id', $shop)->value('name'), $branch);
        return array_filter(['Name' => $nap['shop'], 'Address' => implode(', ', array_unique(array_filter([$nap['address'], self::town($branch), $nap['postcode']]))), 'Phone' => $nap['phone'], 'Website' => $hosts[0] ?? '', 'Hours' => self::hours((int) $branch->id)]);
    }

    /** "Mon to Sat, 9 AM to 6 PM. Sun closed" from the branch's own hours; empty when they are not all set. */
    public static function hours(int $branch): string
    {
        $h = DB::table('ra_branch_hours')->where('ra_branch_id', $branch)->get()->keyBy('weekday'); $days = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']; $runs = [];
        $t = fn ($x) => str_replace(':00', '', date('g:i A', strtotime('2026-01-01 '.$x)));
        foreach (range(1, 7) as $d) {
            if (!($r = $h[$d] ?? null) || (!$r->closed && !($r->opens && $r->closes))) return '';
            $say = $r->closed ? 'closed' : $t($r->opens).' to '.$t($r->closes); $n = count($runs) - 1;
            if ($n >= 0 && $runs[$n][2] === $say) $runs[$n][1] = $d; else $runs[] = [$d, $d, $say];
        }
        return implode('. ', array_map(fn ($r) => $days[$r[0]].($r[1] > $r[0] ? ($r[1] === $r[0] + 1 ? ' and ' : ' to ').$days[$r[1]] : '').($r[2] === 'closed' ? ' closed' : ', '.$r[2]), $runs));
    }

    public static function save(int $shop, int $user, object $branch, string $tab, string $key, string $say, array $d): void
    {
        $s = self::sites($tab, $branch)[$key] ?? null; abort_unless($s, 404);
        $name = $s['saved'] ?? $s['name']; $now = ['status' => self::SAY[$say], 'checked_on' => now('Europe/London')->toDateString(), 'updated_by' => $user, 'updated_at' => now()];
        // "It's done" and "I was already there" mean the details are right now, so an old wrong detail is not kept.
        if ($say === 'wrong') $now += ['listed_phone' => $d['phone'] ?? null, 'listed_address' => $d['address'] ?? null]; elseif ($say !== 'skip') $now += ['listed_name' => null, 'listed_phone' => null, 'listed_address' => null, 'listed_postcode' => null];
        DB::transaction(function () use ($shop, $branch, $name, $s, $now, $user, $say, $key) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $row = DB::table('ra_seo_listings')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('kind', 'directory')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->orderBy('id')->first();
            $row ? DB::table('ra_seo_listings')->where('id', $row->id)->update($now) : DB::table('ra_seo_listings')->insert($now + ['ra_shop_id' => $shop, 'ra_branch_id' => $branch->id, 'kind' => 'directory', 'name' => $name, 'url' => null, 'created_at' => now()]);
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => 'marketing.listing', 'details' => json_encode(['branch' => (int) $branch->id, 'site' => $key, 'say' => $say]), 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** [listed, of] for the branch that is furthest along. */
    public static function count(int $shop): array
    {
        $names = array_map(fn ($s) => $s['saved'] ?? $s['name'], (array) config('ra_listing_sites.national'));
        $n = (int) DB::table('ra_seo_listings')->where('ra_shop_id', $shop)->where('kind', 'directory')->where('status', 'live')->whereIn('name', $names)->groupBy('ra_branch_id')->selectRaw('COUNT(DISTINCT name) n')->pluck('n')->max();
        return [$n, count($names)];
    }
}
