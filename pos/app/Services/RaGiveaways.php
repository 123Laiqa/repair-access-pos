<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Giveaways (17 Dec brief, item 10). Free private entry, terms shown before anyone enters,
 * local and UK-wide winners drawn at random once, with an audit row. Nothing is posted or sent by itself.
 */
class RaGiveaways
{
    public const METHOD = 'Random pick by computer (PHP random_int), local prizes first, then UK-wide';

    public static function available(): bool
    {
        return (bool) config('ra_giveaways.enabled') && Schema::hasTable('ra_giveaways');
    }

    /** UK postcode outward code (BB11 from "bb11 2ab"), or null if it doesn't look like a UK postcode. */
    public static function outward(string $postcode): ?string
    {
        $p = strtoupper(preg_replace('/\s+/', '', $postcode));
        if (!preg_match('/^([A-Z]{1,2}[0-9][A-Z0-9]?)([0-9][A-Z]{2})$/', $p, $m)) return null;
        return $m[1];
    }

    /** Normalise "bb11, BB12 ol" to "BB11 BB12 OL"; drops anything that isn't a postcode area or district. */
    public static function areas(?string $raw): string
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', strtoupper((string) $raw)) as $a)
            if (preg_match('/^[A-Z]{1,2}([0-9][A-Z0-9]?)?$/', $a)) $out[$a] = true;
        return implode(' ', array_keys($out));
    }

    public static function isLocal(string $outward, ?string $areas): bool
    {
        foreach (array_filter(explode(' ', (string) $areas)) as $a) {
            if ($outward === $a) return true;
            if (ctype_alpha($a) && str_starts_with($outward, $a) && ctype_digit($outward[strlen($a)] ?? 'x')) return true;
        }
        return false;
    }

    /** Postcode district of the shop's first active branch, to suggest as the local area. */
    public static function suggestedArea(int $shop): string
    {
        $pc = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNotNull('postcode')->orderBy('id')->value('postcode');
        return $pc ? (self::outward($pc) ?? '') : '';
    }

    public static function forShop(int $shop)
    {
        return DB::table('ra_giveaways')->where('ra_shop_id', $shop)->orderByDesc('id')->get()->map(fn ($g) => self::refresh($g));
    }

    public static function find(int $shop, int $id): object
    {
        $g = DB::table('ra_giveaways')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($g, 404);
        return self::refresh($g);
    }

    /** An open giveaway past its end date counts as closed. */
    public static function refresh(object $g): object
    {
        if ($g->status === 'open' && now()->gte(Carbon::parse($g->ends_at))) {
            DB::table('ra_giveaways')->where('id', $g->id)->where('status', 'open')->update(['status' => 'closed', 'updated_at' => now()]);
            $g->status = 'closed';
        }
        return $g;
    }

    public static function save(int $shop, ?int $id, array $d, int $by): int
    {
        $row = [
            'title' => trim($d['title']), 'prizes' => trim($d['prizes']),
            'local_winners' => (int) ($d['local_winners'] ?? 0), 'uk_winners' => (int) ($d['uk_winners'] ?? 0),
            'local_areas' => self::areas($d['local_areas'] ?? '') ?: null,
            'eligibility' => trim((string) ($d['eligibility'] ?? '')) ?: null,
            'min_age' => ($d['min_age'] ?? null) ? (int) $d['min_age'] : null,
            'pickup_rule' => trim((string) ($d['pickup_rule'] ?? '')) ?: null,
            'starts_at' => Carbon::parse($d['starts_at']), 'ends_at' => Carbon::parse($d['ends_at']), 'updated_at' => now(),
        ];
        if ($row['local_winners'] + $row['uk_winners'] < 1)
            throw ValidationException::withMessages(['uk_winners' => 'Set at least one winner.']);
        if ($row['local_winners'] > 0 && !$row['local_areas'])
            throw ValidationException::withMessages(['local_areas' => 'Add the postcode areas that count as local, such as BB11 BB12, or set local winners to 0.']);
        if ($id) {
            $done = DB::table('ra_giveaways')->where('ra_shop_id', $shop)->where('id', $id)->where('status', 'draft')->update($row);
            abort_unless($done, 409, 'Only a draft giveaway can be changed.');
            return $id;
        }
        return (int) DB::table('ra_giveaways')->insertGetId($row + ['ra_shop_id' => $shop, 'public_token' => Str::random(32),
            'status' => 'draft', 'created_by' => $by, 'created_at' => now()]);
    }

    /** The terms entrants see before they enter. Fixed on the giveaway when it opens. */
    public static function terms(object $g, string $shopName): string
    {
        $fmt = fn ($t) => Carbon::parse($t)->timezone(config('app.timezone'))->format('j F Y, H:i');
        $total = $g->local_winners + $g->uk_winners;
        $lines = [
            "Promoter: {$shopName}.",
            'Free to enter. No purchase is needed, and buying something does not improve your chance.',
            'Opens '.$fmt($g->starts_at).' and closes '.$fmt($g->ends_at).'. Entries after it closes are not counted.',
            'One entry per person, using one email address. Entries are private and are never shown on this page or elsewhere.',
            'You do not need to follow, like, tag or share anything to enter.',
            'Who can enter: people living in the UK'.($g->min_age ? " aged {$g->min_age} or over" : '').'.'.($g->eligibility ? ' '.$g->eligibility : ''),
            'Prizes: '.preg_replace('/\s*\R\s*/', '; ', trim($g->prizes)).'.',
        ];
        if ($g->local_winners > 0) {
            $lines[] = "There are {$total} winners. First, {$g->local_winners} ".Str::plural('winner', $g->local_winners)
                ." will be picked from entrants whose postcode is in {$g->local_areas}."
                .($g->uk_winners > 0 ? " Then {$g->uk_winners} ".Str::plural('winner', $g->uk_winners)
                    .' will be picked from all other entrants anywhere in the UK, including local entrants who were not picked in the first draw.' : '')
                .' Nobody can win twice. If there are not enough local entrants, the local prizes left over are not drawn.';
        } else {
            $lines[] = "There ".($total === 1 ? 'is 1 winner' : "are {$total} winners").', picked from all entrants anywhere in the UK. Nobody can win twice.';
        }
        $lines[] = 'Winners are picked at random by computer after the giveaway closes, and a record of the draw is kept.';
        $lines[] = 'We will contact winners using the email address they entered.';
        if ($g->pickup_rule) $lines[] = 'Collecting the prize: '.$g->pickup_rule;
        $lines[] = 'If you win, we may ask whether you are happy to be filmed or photographed collecting your prize. That is a separate choice, it is up to you, and saying no does not affect your prize.';
        $lines[] = "We use your entry details only to run this giveaway and contact the winners. We do not add you to marketing emails because you entered.";
        return implode("\n", $lines);
    }

    public static function open(int $shop, int $id, string $shopName): void
    {
        $g = self::find($shop, $id);
        abort_unless($g->status === 'draft', 409, 'This giveaway is already open or finished.');
        abort_unless(now()->lt(Carbon::parse($g->ends_at)), 422, 'The end date has passed. Change the dates first.');
        DB::table('ra_giveaways')->where('id', $id)->where('status', 'draft')->update(['status' => 'open', 'opened_at' => now(),
            'terms_snapshot' => self::terms($g, $shopName), 'updated_at' => now()]);
    }

    public static function close(int $shop, int $id): void
    {
        $g = self::find($shop, $id);
        abort_unless($g->status === 'open', 409, 'Only an open giveaway can be closed.');
        DB::table('ra_giveaways')->where('id', $id)->where('status', 'open')->update(['status' => 'closed', 'ends_at' => now(), 'updated_at' => now()]);
    }

    /**
     * The website banner for the shop's current giveaway: only while the switch is on and a giveaway is open
     * and running now. Title, a short prize line, the end date and the public entry page; nothing about entrants.
     */
    public static function websiteBanner(int $shop): ?array
    {
        if (!self::available()) return null;
        $now = now();
        $g = DB::table('ra_giveaways')->where('ra_shop_id', $shop)->where('status', 'open')
            ->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->orderBy('ends_at')->first();
        if (!$g) return null;
        return ['title' => (string) $g->title, 'prizes' => Str::limit(preg_replace('/\s+/', ' ', (string) $g->prizes), 160),
            'endsAt' => Carbon::parse($g->ends_at)->timezone('Europe/London')->format('j F Y, H:i'), 'url' => '/giveaway/'.$g->public_token];
    }

    /** Public page: only open giveaways (or closed ones, to say so) of this switch. */
    public static function byToken(string $token): ?object
    {
        $g = DB::table('ra_giveaways')->where('public_token', $token)->whereIn('status', ['open', 'closed', 'drawn'])->first();
        return $g ? self::refresh($g) : null;
    }

    /** Returns true for a new entry, false if that email had already entered (shown the same way). */
    public static function enter(object $g, array $d): bool
    {
        abort_unless($g->status === 'open' && now()->gte(Carbon::parse($g->starts_at)), 409);
        $outward = self::outward($d['postcode']);
        if (!$outward) throw ValidationException::withMessages(['postcode' => 'Enter a full UK postcode, such as BB11 2AB.']);
        $pc = strtoupper(preg_replace('/\s+/', '', $d['postcode']));
        return DB::table('ra_giveaway_entries')->insertOrIgnore([
            'ra_giveaway_id' => $g->id, 'name' => trim($d['name']), 'email' => Str::lower(trim($d['email'])),
            'postcode' => substr($pc, 0, -3).' '.substr($pc, -3), 'outward_code' => $outward,
            'filming_ok' => !empty($d['filming_ok']), 'created_at' => now(), 'updated_at' => now(),
        ]) > 0;
    }

    public static function counts(object $g): array
    {
        $entries = DB::table('ra_giveaway_entries')->where('ra_giveaway_id', $g->id)->get(['outward_code']);
        return ['total' => $entries->count(), 'local' => $entries->filter(fn ($e) => self::isLocal($e->outward_code, $g->local_areas))->count()];
    }

    /** Draw once, after it closes. Local prizes first, then UK-wide from everyone not yet picked. */
    public static function draw(int $shop, int $id, int $by): void
    {
        DB::transaction(function () use ($shop, $id, $by) {
            $g = DB::table('ra_giveaways')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
            abort_unless($g, 404);
            $g = self::refresh($g);
            abort_unless($g->status === 'closed', 409, 'The draw happens once, after the giveaway closes.');
            abort_if(DB::table('ra_giveaway_draws')->where('ra_giveaway_id', $id)->exists(), 409, 'This giveaway has already been drawn.');
            $entries = DB::table('ra_giveaway_entries')->where('ra_giveaway_id', $id)->orderBy('id')->get(['id', 'outward_code']);
            $local = $entries->filter(fn ($e) => self::isLocal($e->outward_code, $g->local_areas))->pluck('id')->all();
            $picked = [];
            $pick = function (array $pool, int $n) use (&$picked): array {
                $pool = array_values(array_diff($pool, $picked));
                $out = [];
                for ($i = 0; $i < $n && $pool; $i++) {
                    $k = random_int(0, count($pool) - 1);
                    $out[] = $pool[$k];
                    array_splice($pool, $k, 1);
                }
                $picked = array_merge($picked, $out);
                return $out;
            };
            $localWin = $pick($local, (int) $g->local_winners);
            $ukPool = count(array_diff($entries->pluck('id')->all(), $picked));
            $ukWin = $pick($entries->pluck('id')->all(), (int) $g->uk_winners);
            $pos = 0;
            foreach ([['local', $localWin], ['uk', $ukWin]] as [$poolName, $ids])
                foreach ($ids as $eid)
                    DB::table('ra_giveaway_winners')->insert(['ra_giveaway_id' => $id, 'ra_giveaway_entry_id' => $eid, 'pool' => $poolName,
                        'position' => ++$pos, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_giveaway_draws')->insert(['ra_giveaway_id' => $id, 'drawn_by' => $by, 'entries_total' => $entries->count(),
                'local_pool' => count($local), 'uk_pool' => $ukPool, 'method' => self::METHOD,
                'entries_hash' => hash('sha256', $entries->pluck('id')->implode(',')),
                'unfilled' => ($g->local_winners + $g->uk_winners) - count($picked), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_giveaways')->where('id', $id)->update(['status' => 'drawn', 'updated_at' => now()]);
        });
    }

    public static function winners(object $g)
    {
        return DB::table('ra_giveaway_winners as w')->join('ra_giveaway_entries as e', 'e.id', '=', 'w.ra_giveaway_entry_id')
            ->where('w.ra_giveaway_id', $g->id)->orderBy('w.position')->get(['w.pool', 'w.position', 'e.name', 'e.email', 'e.postcode', 'e.filming_ok']);
    }

    /** After the draw, remove entries that didn't win. Winners stay so the shop can hand over prizes. */
    public static function clearEntries(int $shop, int $id): int
    {
        $g = self::find($shop, $id);
        abort_unless($g->status === 'drawn', 409, 'Entries can be removed once the draw is done.');
        $keep = DB::table('ra_giveaway_winners')->where('ra_giveaway_id', $id)->pluck('ra_giveaway_entry_id');
        return DB::table('ra_giveaway_entries')->where('ra_giveaway_id', $id)->whereNotIn('id', $keep)->delete();
    }
}
