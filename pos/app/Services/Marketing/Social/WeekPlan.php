<?php

namespace App\Services\Marketing\Social;

use App\Models\User;
use App\Services\{RaGbpApi, RaMarketing};
use App\Services\Marketing\Screens\Screens;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, Crypt, DB, Http};
use Illuminate\Validation\ValidationException;

/** The week of posts. Eva writes them once, the owner says yes to each one, and only then does it join the posts that go out. */
final class WeekPlan
{
    public const TIMES = ['10:00', '12:00', '17:30', '19:00'];
    public const GOES_TO = ['facebook' => ['Facebook', 'people'], 'instagram' => ['Instagram', 'camera'], 'tiktok' => ['TikTok', 'clip2'], 'gbp' => ['Google profile', 'shop']];

    private static function no(string $why, string $field = 'post'): never { throw ValidationException::withMessages([$field => $why]); }
    private static function now(): CarbonImmutable { return CarbonImmutable::now('Europe/London'); }
    public static function at(object $p): CarbonImmutable { return CarbonImmutable::parse(substr($p->day, 0, 10).' '.$p->time, 'Europe/London'); }

    /** This week, or next week once its last day is here. */
    public static function monday(?string $asked = null): CarbonImmutable
    {
        $now = self::now(); $m = $asked ? CarbonImmutable::parse($asked, 'Europe/London')->startOfWeek() : ($now->isoWeekday() === 7 ? $now->addDay() : $now)->startOfWeek();

        return $m->max($now->startOfWeek()->subWeeks(8))->min($now->startOfWeek()->addWeeks(4));
    }

    /** @return Collection<int, object> the week's posts, written on the first visit */
    public static function open(User $u, CarbonImmutable $monday): Collection
    {
        $shop = (int) $u->ra_shop_id; $now = self::now();
        if ($monday->addDays(6)->toDateString() >= $now->toDateString() && !DB::table('ra_week_plans')->where('ra_shop_id', $shop)->where('monday', $monday->toDateString())->exists()) {
            $time = self::bestTime($shop); // may ask Instagram, so outside the lock
            DB::transaction(function () use ($shop, $monday, $time) {
                if (DB::table('ra_week_plans')->insertOrIgnore(['ra_shop_id' => $shop, 'monday' => $monday->toDateString(), 'created_at' => now(), 'updated_at' => now()])) self::write($shop, $monday, $time);
            });
        }

        return self::posts($shop, $monday);
    }

    public static function posts(int $shop, CarbonImmutable $monday): Collection
    {
        $rows = DB::table('ra_week_posts')->where('ra_shop_id', $shop)->where('day', '>=', $monday->toDateString())->where('day', '<', $monday->addDays(7)->toDateString())->where('status', '!=', 'skipped')->orderBy('day')->orderBy('time')->orderBy('id')->get();
        $sent = DB::table('ra_social_posts')->whereIn('id', $rows->pluck('ra_social_post_id')->filter())->pluck('status', 'id');

        return $rows->each(fn ($p) => self::dress($p, $sent[$p->ra_social_post_id] ?? null));
    }

    private static function dress(object $p, ?string $sent): void
    {
        $p->day = substr($p->day, 0, 10); $p->targets = json_decode($p->targets, true) ?: []; $p->art = json_decode((string) $p->art, true); $p->at = self::at($p);
        // What the card says: yes | ask | photo | late | out | failed
        $p->state = $p->status === 'yes' ? (['done' => 'out', 'publishing' => 'out', 'partly' => 'failed', 'failed' => 'failed'][$sent] ?? 'yes') : ($p->at->isPast() ? 'late' : ($p->kind === 'before_after' && !$p->ra_design_job_id ? 'photo' : 'ask'));
    }

    public static function find(int $shop, int $id, bool $lock = false): object
    {
        $p = DB::table('ra_week_posts')->where('ra_shop_id', $shop)->where('id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->first(); abort_unless($p, 404);
        self::dress($p, $p->ra_social_post_id ? DB::table('ra_social_posts')->where('id', $p->ra_social_post_id)->value('status') : null);

        return $p;
    }

    /** Posts still waiting for a yes in the week the page opens on. */
    public static function waiting(int $shop): int
    {
        $m = self::monday(); $now = self::now();
        return DB::table('ra_week_posts')->where('ra_shop_id', $shop)->where('status', 'draft')->whereBetween('day', [$m->toDateString(), $m->addDays(6)->toDateString()])
            ->where(fn ($q) => $q->where('day', '>', $now->toDateString())->orWhere(fn ($q) => $q->where('day', $now->toDateString())->where('time', '>', $now->format('H:i'))))->count();
    }

    // ---- Writing the week ----

    private static function write(int $shop, CarbonImmutable $monday, array $time): void
    {
        $b = Facts::branch($shop); $now = self::now(); $keys = self::keys($shop, $monday); $n = 0;
        foreach (range(0, 6) as $i) {
            $day = $monday->addDays($i); $shut = Facts::closed($shop, $b, $day->toDateString());
            if ($shut || ($shut === null && $i === 6) || $n >= 5 || !$keys) continue;
            $at = $day->setTimeFromTimeString($time['time']); if ($at->lt($now->addMinutes(30))) continue;
            $key = array_shift($keys); $d = Drafts::make($shop, $key, 'normal', $day->toDateString()); if (!$d) continue;
            self::insert($shop, $b?->id, $day->toDateString(), $time['time'], $key, $d); $n++;
        }
    }

    /** What this week can truthfully be about, best mix first, leaving out what the last three weeks already said. */
    private static function keys(int $shop, CarbonImmutable $monday): array
    {
        $said = DB::table('ra_week_posts')->where('ra_shop_id', $shop)->where('day', '>=', $monday->subWeeks(3)->toDateString())->pluck('from_key')->concat(DB::table('ra_idea_passes')->where('ra_shop_id', $shop)->pluck('from_key'))->flip();
        $week = (int) $monday->format('W'); $tips = array_keys(Drafts::TIPS); $tips = array_map(fn ($i) => 'tip:'.$tips[($week + $shop + $i) % count($tips)], range(0, count($tips) - 1));
        $day = $monday->max(self::now()); $fresh = fn (array $k) => array_values(array_filter($k, fn ($x) => !isset($said[$x])));
        $repairs = $fresh(Facts::repairs($shop)->map(fn ($r) => "repair:$r->id")->all()); $phones = $fresh(Facts::phones($shop)->map(fn ($p) => "phone:$p->id")->all()); $tips = $fresh($tips) ?: $tips;
        $offer = $fresh(Facts::offers($shop, $day->toDateString())->map(fn ($o) => "offer:$o->id")->all()); $hours = $fresh(array_map(fn ($d) => "hours:$d", Facts::specialClosures($shop, Facts::branch($shop), $day)));

        return array_values(array_filter([$tips[0] ?? null, $offer[0] ?? $repairs[0] ?? null, $hours[0] ?? $phones[0] ?? ($offer ? $repairs[0] ?? null : $repairs[1] ?? null), 'photo:own', $offer || $hours ? $repairs[1] ?? $repairs[0] ?? null : $repairs[2] ?? $tips[1] ?? null, $tips[1] ?? null]));
    }

    private static function insert(int $shop, ?int $branch, string $day, string $time, ?string $key, array $d): int
    {
        return DB::table('ra_week_posts')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'day' => $day, 'time' => $time, 'kind' => $d['kind'], 'from_key' => $key, 'title' => mb_substr($d['title'], 0, 80), 'words' => $d['words'],
            'art' => $d['art'] ? json_encode($d['art']) : null, 'targets' => json_encode(self::places($shop, $d['targets'])), 'note' => $d['note'] === null ? null : mb_substr($d['note'], 0, 255), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The planned places that are connected; when none is, the plan stands so the owner can see where it would go. */
    private static function places(int $shop, array $want): array
    {
        $on = array_keys(array_filter(self::connected($shop)));
        return array_values(array_intersect($want, $on)) ?: (array_values(array_diff($on, ['tiktok'])) ? [array_values(array_diff($on, ['tiktok']))[0]] : $want);
    }

    /** @return array<string, bool> */
    public static function connected(int $shop): array
    {
        return ['facebook' => (bool) Screens::connection($shop, 'facebook'), 'instagram' => (bool) Screens::connection($shop, 'instagram'), 'tiktok' => (bool) Screens::connection($shop, 'tiktok'), 'gbp' => RaGbpApi::connected($shop)];
    }

    /** The hour the shop's own Instagram posts did best at. Without a connection or enough posts it is a usual hour, and the page says so. @return array{time:string, own:bool} */
    public static function bestTime(int $shop): array
    {
        $usual = ['time' => '19:00', 'own' => false]; $c = Screens::connection($shop, 'instagram');
        if (!$c || $c->provider === 'fake' || !preg_match('/^\d+$/', (string) $c->account_id)) return $usual;

        return Cache::remember("ra-week-time-$shop", now()->addDays(6), function () use ($c, $usual) {
            try { $posts = Http::timeout(6)->connectTimeout(4)->get(config('ra_marketing.social.graph', config('ra_research.graph'))."/$c->account_id/media", ['fields' => 'timestamp,like_count,comments_count', 'limit' => 50, 'access_token' => Crypt::decryptString($c->token_encrypted)])->json('data'); } catch (\Throwable) { return $usual; }
            return self::hourFrom((array) $posts) ?? $usual;
        });
    }

    /** At least ten posts, and two at the hour, or it proves nothing. */
    public static function hourFrom(array $posts): ?array
    {
        if (count($posts) < 10) return null;
        $best = collect($posts)->filter(fn ($p) => !empty($p['timestamp']))->groupBy(fn ($p) => CarbonImmutable::parse($p['timestamp'])->tz('Europe/London')->format('H'))
            ->filter(fn ($g, $h) => count($g) > 1 && (int) $h >= 8 && (int) $h <= 21)->map(fn ($g) => $g->avg(fn ($p) => (int) ($p['like_count'] ?? 0) + 2 * (int) ($p['comments_count'] ?? 0)))->sortDesc()->keys()->first();

        return $best === null ? null : ['time' => sprintf('%02d:00', $best), 'own' => true];
    }

    // ---- Changing a draft ----

    /** The four quick changes. They work on a draft only. */
    public static function quick(User $u, int $id, string $what): void
    {
        DB::transaction(function () use ($u, $id, $what) {
            $p = self::draft($u, $id); $set = [];
            if ($what === 'time') { $i = array_search($p->time, self::TIMES, true); $set['time'] = self::TIMES[($i === false ? 0 : $i + 1) % count(self::TIMES)]; }
            elseif ($what === 'picture') {
                if (!$p->art) self::no('This post uses your own photo. Tap Change it to add another one.');
                $i = array_search($p->art['look'], Drafts::LOOKS, true); $set = ['art' => json_encode(['look' => Drafts::LOOKS[((int) $i + 1) % count(Drafts::LOOKS)]] + $p->art), 'ra_design_job_id' => null];
            } else {
                $d = $p->from_key ? Drafts::make((int) $u->ra_shop_id, $p->from_key, $what, $p->day) : null; $words = $d['words'] ?? null;
                if (!$words && $what === 'shorter') { preg_match('/^.*?[.!?](?=\s|$)/us', $p->words, $m); $words = $m[0] ?? null; }
                if (!$words || $words === $p->words) self::no($what === 'shorter' ? 'That is already as short as Eva can make it. Tap Change it to write it yourself.' : 'Eva has no friendlier words for this one. Tap Change it to write it yourself.');
                $set['words'] = $words;
            }
            DB::table('ra_week_posts')->where('id', $p->id)->update($set + ['updated_at' => now()]);
        });
    }

    /** @param array{title:string,words:string,day:string,time:string,targets:list<string>,big?:?string,mid?:?string,low?:?string,tiktok_who?:?string} $d */
    public static function change(User $u, int $id, array $d, ?UploadedFile $photo): void
    {
        $shop = (int) $u->ra_shop_id; self::draft($u, $id); self::checkDay($d['day'], $d['time']); $job = $photo ? PostPicture::photo($shop, (int) $u->id, $photo) : null;
        DB::transaction(function () use ($u, $id, $d, $job) {
            $p = self::draft($u, $id); $art = $p->art; if ($art) foreach (['big', 'mid', 'low'] as $k) if (array_key_exists($k, $d)) $art[$k] = trim((string) $d[$k]);
            DB::table('ra_week_posts')->where('id', $p->id)->update(['title' => $d['title'], 'words' => $d['words'], 'day' => $d['day'], 'time' => $d['time'], 'targets' => json_encode(array_values(array_intersect(array_keys(self::GOES_TO), $d['targets']))),
                'art' => $job || !$art ? null : json_encode($art), 'tiktok_who' => ($d['tiktok_who'] ?? null) === 'me' ? 'me' : null, 'updated_at' => now()] + ($job ? ['ra_design_job_id' => $job] : []));
        });
    }

    private static function checkDay(string $day, string $time): void
    {
        $at = CarbonImmutable::parse("$day $time", 'Europe/London');
        if ($at->isPast()) self::no('Choose a time that is still to come.', 'time');
        if ($at->gt(self::now()->addWeeks(5))) self::no('Choose a day in the next five weeks.', 'day');
    }

    private static function draft(User $u, int $id): object
    {
        $p = self::find((int) $u->ra_shop_id, $id, DB::transactionLevel() > 0);
        if ($p->status === 'skipped') self::no('This post was skipped.');
        if ($p->status === 'yes' && $p->state !== 'ask') self::no('You already said yes to this post. Take your yes back first.');

        return $p;
    }

    /** The owner writes one themselves, or takes an idea into the week. @return int */
    public static function add(User $u, ?string $key = null): int
    {
        $shop = (int) $u->ra_shop_id; $b = Facts::branch($shop); $now = self::now(); $time = DB::table('ra_week_posts')->where('ra_shop_id', $shop)->orderByDesc('id')->value('time') ?? '19:00';
        $d = $key ? Drafts::make($shop, $key) : ['kind' => 'own', 'title' => 'Your own post', 'words' => '', 'art' => null, 'targets' => ['facebook'], 'note' => null];
        if (!$d) self::no('That idea is out of date: the price, offer or stock behind it has changed.');
        if ($key && ($was = DB::table('ra_week_posts')->where('ra_shop_id', $shop)->where('from_key', $key)->where('day', '>=', $now->toDateString())->where('status', '!=', 'skipped')->value('id'))) return (int) $was;
        $taken = DB::table('ra_week_posts')->where('ra_shop_id', $shop)->where('day', '>=', $now->toDateString())->where('status', '!=', 'skipped')->pluck('day')->map(fn ($x) => substr($x, 0, 10))->flip(); $first = null;
        for ($i = 0; $i < 14; $i++) {
            $day = $now->addDays($i); if ($day->setTimeFromTimeString($time)->lt($now->addMinutes(30)) || Facts::closed($shop, $b, $day->toDateString())) continue;
            $first ??= $day->toDateString(); if (!isset($taken[$day->toDateString()])) { $first = $day->toDateString(); break; }
        }

        return self::insert($shop, $b?->id, $first ?? $now->addDay()->toDateString(), $time, $key, $d);
    }

    // ---- The owner's answer ----

    public static function yes(User $u, int $id): object
    {
        abort_unless($u->ra_role === 'owner', 403, 'Only the shop owner can say yes to a post.'); $shop = (int) $u->ra_shop_id;
        return DB::transaction(function () use ($u, $id, $shop) {
            $p = self::draft($u, $id); $on = self::connected($shop);
            if (trim($p->words) === '') self::no('Write the words first.');
            if (!$p->targets) self::no('Choose where it goes first.', 'targets');
            if ($p->at->isPast()) self::no('That time has passed. Choose another time first.', 'time');
            if (!RaMarketing::socialOn()) self::no('Posting is not switched on for the POS yet.');
            foreach ($p->targets as $t) if (!$on[$t]) self::no(self::GOES_TO[$t][0].' is not connected yet. Connect it, or untick it under Change it.', 'targets');
            if ($p->kind === 'before_after' && !$p->ra_design_job_id) self::no('Add your own photo first.', 'photo');
            if (in_array('tiktok', $p->targets, true) && $p->tiktok_who !== 'me') self::no('Choose who can see it on TikTok first.', 'tiktok_who');
            if (in_array('gbp', $p->targets, true) && !$p->ra_branch_id) self::no('Add a branch first, so Google knows which profile it is for.');
            $now = $p->from_key && $p->kind !== 'before_after' ? Drafts::make($shop, $p->from_key, 'normal', $p->day) : null;
            if ($now && ($old = self::oldFigure($now, $p))) self::no("This post says $old, but your POS now says {$now['art']['big']}. Change it, or skip it and Eva will write a new one.");
            if ($p->from_key && $p->kind !== 'before_after' && !$now) self::no('The price, offer or stock behind this post has changed since Eva wrote it. Skip it, and she will write a new one.');
            $job = $p->ra_design_job_id ?: ($p->art && array_diff($p->targets, ['gbp']) ? PostPicture::card($shop, (int) $u->id, $p->art) : null);
            if (!$job && array_intersect($p->targets, ['instagram', 'tiktok'])) self::no('Instagram and TikTok need a photo. Add one first.', 'photo');
            $post = RaMarketing::createPost($u, $shop, ['targets' => $p->targets, 'caption' => $p->words, 'branch_id' => $p->ra_branch_id, 'design_id' => $job, 'publish_after' => "$p->day $p->time"]);
            RaMarketing::decidePost($shop, $post, $u, true, 'Yes in the week plan');
            DB::table('ra_week_posts')->where('id', $p->id)->update(['status' => 'yes', 'ra_social_post_id' => $post, 'ra_design_job_id' => $job, 'decided_by' => $u->id, 'decided_at' => now(), 'updated_at' => now()]);

            return $p;
        });
    }

    /** A price or percentage still in the words or the picture that is no longer the shop's own. */
    private static function oldFigure(array $now, object $p): ?string
    {
        $figure = '/£[\d,]+(?:\.\d{2})?|\d+%/u'; if (!preg_match($figure, (string) ($now['art']['big'] ?? ''), $m)) return null;
        foreach ([$p->words, (string) ($p->art['big'] ?? '')] as $text) if (preg_match_all($figure, $text, $f) && !in_array($m[0], $f[0], true)) return $f[0][0];

        return null;
    }

    /** Takes a yes back while the post has not started to go out. */
    public static function undo(User $u, int $id): void
    {
        abort_unless($u->ra_role === 'owner', 403, 'Only the shop owner can do this.');
        DB::transaction(function () use ($u, $id) {
            $p = self::find((int) $u->ra_shop_id, $id, true); if ($p->status !== 'yes') return;
            if (!DB::table('ra_social_posts')->where('id', $p->ra_social_post_id)->where('status', 'approved')->update(['status' => 'rejected', 'decision_note' => 'Yes taken back in the week plan', 'updated_at' => now()])) self::no('This post has already gone out.');
            DB::table('ra_week_posts')->where('id', $p->id)->update(['status' => 'draft', 'ra_social_post_id' => null, 'updated_at' => now()]);
            Social::log((int) $u->id, (int) $u->ra_shop_id, 'marketing.week_yes_taken_back', ['post' => (int) $p->id]);
        });
    }

    public static function skip(User $u, int $id): void
    {
        DB::transaction(function () use ($u, $id) {
            $p = self::draft($u, $id);
            DB::table('ra_week_posts')->where('id', $p->id)->update(['status' => 'skipped', 'decided_by' => $u->id, 'decided_at' => now(), 'updated_at' => now()]);
        });
    }
}
