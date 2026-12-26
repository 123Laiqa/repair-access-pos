<?php

namespace App\Services\Marketing\Social;

use App\Models\User;
use App\Services\Platform\RaWebhooks;
use App\Services\RaPlatformAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Shops worth watching. One shared list is kept in Super Admin; each shop can add its own and take any off its own list.
 * About another shop's posts only numbers, dates, links and a subject are kept, never its words or pictures.
 */
final class WatchShops
{
    public const REASONS = ['uk' => 'Not in the UK', 'kind' => 'Not a phone shop', 'weak' => 'Weak posts', 'small' => 'Too small'];
    public const LOOKS_FOR = ['kind' => 'Phone repair shop', 'where' => 'United Kingdom', 'followers' => 10000, 'posts' => 2];
    private const ON = ['facebook', 'instagram', 'tiktok'];

    private static function no(string $why, string $field = 'link'): never { throw ValidationException::withMessages([$field => $why]); }

    // ---- Links ----

    /** Reads a pasted link. @return array{0:string,1:string} channel (or website) and the name on it */
    public static function link(string $text): array
    {
        $t = trim($text); $t = preg_match('#^https?://#i', $t) ? $t : "https://$t"; $p = parse_url($t); $h = preg_replace('/^(www|m|mobile|en-gb)\./', '', strtolower($p['host'] ?? '')); $path = trim(rawurldecode($p['path'] ?? ''), '/'); $one = explode('/', $path)[0];
        if ($h === 'instagram.com') return preg_match('/^[A-Za-z0-9._]{1,30}$/D', $one) && !in_array(strtolower($one), ['p', 'reel', 'reels', 'stories', 'explore', 'accounts', 'tv'], true) ? ['instagram', strtolower($one)] : self::no("Paste the link of the shop's Instagram page, not of one post.");
        if ($h === 'tiktok.com') return preg_match('/^@([A-Za-z0-9._]{2,24})$/D', $one, $m) ? ['tiktok', strtolower($m[1])] : self::no("Paste the link of the shop's TikTok page. It has an @ in it.");
        if ($h === 'facebook.com' || $h === 'fb.com') {
            if ($one === 'profile.php') { parse_str($p['query'] ?? '', $q); if (preg_match('/^\d{5,20}$/D', (string) ($q['id'] ?? ''))) return ['facebook', $q['id']]; }
            if (in_array($one, ['p', 'people'], true) && preg_match('#(\d{8,20})/?$#', $path, $m)) return ['facebook', $m[1]];
            return preg_match('/^[A-Za-z0-9.\-]{3,100}$/D', $one) && !in_array(strtolower($one), ['share', 'groups', 'watch', 'events', 'marketplace', 'sharer', 'sharer.php', 'login', 'reel', 'photo', 'story.php', 'pages', 'p', 'people', 'tr', 'plugins', 'dialog', 'hashtag'], true) ? ['facebook', strtolower($one)] : self::no("Paste the link of the shop's Facebook page, not of one post.");
        }
        if (RaWebhooks::urlProblem("https://$h") || !preg_match('/^[a-z0-9.\-]+$/', $h)) self::no('Paste a Facebook, Instagram or TikTok link.');

        return ['website', "https://$h"];
    }

    public static function url(string $channel, ?string $name): ?string
    {
        return $name ? ['facebook' => ctype_digit($name) ? "https://www.facebook.com/profile.php?id=$name" : "https://www.facebook.com/$name", 'instagram' => "https://www.instagram.com/$name/", 'tiktok' => "https://www.tiktok.com/@$name", 'website' => $name][$channel] : null;
    }

    // ---- One shop's list ----

    private static function dress(object $w): object
    {
        $w->figures = $w->figures && $w->read_at && CarbonImmutable::parse($w->read_at)->gt(now()->subDays((int) config('ra_social_screens.keep_days'))) ? json_decode($w->figures, true) : null;
        return $w;
    }

    /** Its own additions first, then the shared list without the ones it took off. @return Collection<int, object> */
    public static function list(int $shop): Collection
    {
        return DB::table('ra_watch_shops as w')->where(fn ($q) => $q->where('w.ra_shop_id', $shop)->orWhere(fn ($q) => $q->whereNull('w.ra_shop_id')->where('w.status', 'kept')))
            ->whereNotExists(fn ($q) => $q->from('ra_watch_hidden as h')->whereColumn('h.ra_watch_shop_id', 'w.id')->where('h.ra_shop_id', $shop))->orderByRaw('CASE WHEN w.ra_shop_id IS NULL THEN 1 ELSE 0 END')->orderBy('w.name')->limit(300)->get(['w.*'])->map(self::dress(...));
    }

    public static function seen(int $shop, int $id): ?object
    {
        return self::list($shop)->firstWhere('id', $id);
    }

    public static function add(User $u, string $link, ?string $name, ?string $town): int
    {
        $shop = (int) $u->ra_shop_id; [$ch, $who] = self::link($link);
        if ($ch === 'website') self::no('Paste the Facebook, Instagram or TikTok link. The posts are there, not on the website.');
        if ($w = self::list($shop)->first(fn ($w) => $w->$ch !== null && strcasecmp($w->$ch, $who) === 0)) return (int) $w->id;
        if ($h = DB::table('ra_watch_hidden as h')->join('ra_watch_shops as w', 'w.id', '=', 'h.ra_watch_shop_id')->where('h.ra_shop_id', $shop)->where("w.$ch", $who)->first(['h.id', 'w.id as wid'])) { DB::table('ra_watch_hidden')->where('id', $h->id)->delete(); return (int) $h->wid; }
        if (DB::table('ra_watch_shops')->where('ra_shop_id', $shop)->count() >= (int) config('ra_social_screens.most_own')) self::no('You already watch '.config('ra_social_screens.most_own').' shops of your own. Take one off first.');
        $id = DB::table('ra_watch_shops')->insertGetId(['ra_shop_id' => $shop, 'name' => self::name($name, $who), 'town' => self::short($town, 80), $ch => $who, 'status' => 'kept', 'added_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        Social::log((int) $u->id, $shop, 'watch.added', ['watch' => $id, 'on' => $ch]);

        return $id;
    }

    /** Adds a missing page to one of the shop's own additions. */
    public static function complete(?User $u, int $id, string $link, bool $admin = false): void
    {
        $w = DB::table('ra_watch_shops')->where('id', $id)->when($admin, fn ($q) => $q->whereNull('ra_shop_id'), fn ($q) => $q->where('ra_shop_id', $u->ra_shop_id))->first(); abort_unless($w, 404); [$ch, $who] = self::link($link);
        DB::table('ra_watch_shops')->where('id', $id)->update([$ch => $who, 'updated_at' => now()] + ($ch === 'instagram' ? ['figures' => null, 'read_at' => null, 'tried_at' => null] : []));
    }

    /** Off this shop's list only. */
    public static function remove(User $u, int $id): void
    {
        $shop = (int) $u->ra_shop_id; $w = self::seen($shop, $id); if (!$w) return;
        if ((int) $w->ra_shop_id === $shop) DB::table('ra_watch_shops')->where('id', $id)->where('ra_shop_id', $shop)->delete();
        else DB::table('ra_watch_hidden')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_watch_shop_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Social::log((int) $u->id, $shop, 'watch.removed', ['watch' => $id]);
    }

    private static function short(?string $t, int $n): ?string { $t = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $t))); return $t === '' ? null : mb_substr($t, 0, $n); }
    private static function name(?string $name, string $handle): string { return self::short($name, 100) ?? mb_substr(ucwords(trim(preg_replace('/[._\-]+/', ' ', $handle))), 0, 100); }

    // ---- Super Admin's list ----

    public static function admin(?string $status = null): Collection
    {
        return DB::table('ra_watch_shops')->whereNull('ra_shop_id')->when($status, fn ($q) => $q->where('status', $status))->orderByDesc('id')->limit(500)->get()->map(self::dress(...));
    }

    public static function adminAdd(int $actor, array $d, string $by = 'hand'): int
    {
        $row = [];
        foreach (['facebook', 'instagram', 'tiktok', 'website'] as $ch) if (trim((string) ($d[$ch] ?? '')) !== '') { [$is, $who] = self::link($d[$ch]); if ($is !== $ch) self::no("That is not a $ch link.", $ch); $row[$ch] = $who; }
        if (!array_intersect_key($row, array_flip(self::ON))) self::no('Paste at least one Facebook, Instagram or TikTok link.', 'facebook');
        foreach (self::ON as $ch) if (isset($row[$ch]) && ($was = DB::table('ra_watch_shops')->whereNull('ra_shop_id')->where($ch, $row[$ch])->first())) { if ($by === 'search') return 0; self::no("$was->name is already here".($was->status === 'rejected' ? ', under Rejected.' : '.'), $ch); }
        if (DB::table('ra_watch_shops')->whereNull('ra_shop_id')->where('status', '!=', 'rejected')->count() >= (int) config('ra_social_screens.most_shared')) self::no('The list is full.', 'facebook');
        $id = DB::table('ra_watch_shops')->insertGetId($row + ['ra_shop_id' => null, 'name' => self::name($d['name'] ?? null, $row['facebook'] ?? $row['instagram'] ?? $row['tiktok']), 'town' => self::short($d['town'] ?? null, 80), 'status' => 'new', 'example' => !empty($d['example']), 'found_by' => $by, 'added_by' => $actor ?: null, 'created_at' => now(), 'updated_at' => now()]);
        if ($actor) Social::log($actor, null, 'watch.shared_added', ['watch' => $id]);

        return $id;
    }

    /** Keep puts it on every shop's list. Reject needs a reason, and "new" puts a name back. */
    public static function decide(int $actor, int $id, string $status, ?string $reason = null): void
    {
        abort_unless(in_array($status, ['new', 'kept', 'rejected'], true), 422); if ($status === 'rejected' && !isset(self::REASONS[$reason])) self::no('Tap why.', 'reason');
        $n = DB::table('ra_watch_shops')->whereNull('ra_shop_id')->where('id', $id)->update(['status' => $status, 'reason' => $status === 'rejected' ? $reason : null, 'decided_by' => $actor, 'decided_at' => now(), 'updated_at' => now()]); abort_unless($n, 404);
        Social::log($actor, null, "watch.shared_$status", ['watch' => $id, 'reason' => $reason]);
    }

    public static function settings(): object
    {
        $s = DB::table('ra_watch_settings')->orderBy('id')->first();
        if (!$s) { DB::table('ra_watch_settings')->insert(['looks_for' => json_encode(self::LOOKS_FOR), 'created_at' => now(), 'updated_at' => now()]); $s = DB::table('ra_watch_settings')->orderBy('id')->first(); }
        $s->looks_for = (json_decode((string) $s->looks_for, true) ?: []) + self::LOOKS_FOR;
        if ($s->search_month !== now()->format('Y-m')) $s->search_used = 0;

        return $s;
    }

    public static function saveSettings(int $actor, array $set): void
    {
        DB::table('ra_watch_settings')->where('id', self::settings()->id)->update($set + ['updated_at' => now()]); Social::log($actor, null, 'watch.settings', array_keys($set));
    }

    /** What the finder agent is to be told each week. The agent itself is not switched on. */
    public static function brief(): string
    {
        $s = self::settings()->looks_for; $all = self::admin(); $good = $all->where('example', true)->pluck('name')->join(', '); $why = $all->where('status', 'rejected')->countBy('reason')->map(fn ($n, $r) => (self::REASONS[$r] ?? 'Other').": $n")->join(', ');
        return "Look for: {$s['kind']}, {$s['where']}, at least ".number_format($s['followers'])." followers, at least {$s['posts']} new posts a week.\nShops we call good: ".($good ?: 'none given yet').".\nKept: ".$all->where('status', 'kept')->count().'. Rejected: '.($why ?: 'none').'.';
    }

    // ---- Figures: one reading a week from the platform's own Instagram account serves every shop ----

    private static function reader(): ?array
    {
        if (!Schema::hasTable('ra_research_connections')) return null;
        $c = DB::table('ra_research_connections')->whereNull('ra_shop_id')->where('provider', 'meta')->whereNotNull('ig_business_id')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->orderByDesc('id')->first();
        return $c ? [Crypt::decryptString($c->token_encrypted), $c->ig_business_id] : null;
    }

    public static function canRead(): bool { return (bool) self::reader(); }

    /** Reads the ones that are due, and wipes figures too old to show. @return array{read:int,missed:int,wiped:int} */
    public static function readDue(int $most = 25): array
    {
        $out = ['read' => 0, 'missed' => 0, 'wiped' => DB::table('ra_watch_shops')->whereNotNull('figures')->where('read_at', '<', now()->subDays((int) config('ra_social_screens.keep_days')))->update(['figures' => null, 'read_at' => null])];
        if (!($r = self::reader())) return $out; $old = now()->subDays((int) config('ra_social_screens.read_every_days'));
        $done = []; // the same shop may be on many lists
        foreach (DB::table('ra_watch_shops')->whereNotNull('instagram')->where('status', '!=', 'rejected')->where(fn ($q) => $q->whereNull('tried_at')->orWhere('tried_at', '<', $old))->orderBy('tried_at')->limit($most)->pluck('instagram')->unique() as $name) {
            $set = ['tried_at' => now()];
            try {
                $a = Http::timeout(20)->get(config('ra_research.graph')."/$r[1]", ['fields' => "business_discovery.username($name){username,followers_count,media.limit(30){caption,like_count,comments_count,permalink,timestamp,media_type}}", 'access_token' => $r[0]]);
                if (in_array($a->json('error.code'), [4, 17, 32, 190, 613], true)) break; // Meta asked us to stop, or the sign-in ended
                if ($d = $a->json('business_discovery')) $set += ['figures' => json_encode(self::figures($d)), 'read_at' => now()];
            } catch (\Throwable) {}
            DB::table('ra_watch_shops')->where('instagram', $name)->update($set); $out[isset($set['read_at']) ? 'read' : 'missed']++;
        }

        return $out;
    }

    /** Numbers, links and a subject. The caption is read once for the subject and thrown away. */
    public static function figures(array $d): array
    {
        $posts = collect($d['media']['data'] ?? [])->filter(fn ($p) => !empty($p['timestamp']))->map(fn ($p) => ['on' => CarbonImmutable::parse($p['timestamp'])->tz('Europe/London')->toDateString(), 'likes' => isset($p['like_count']) ? (int) $p['like_count'] : null, 'comments' => (int) ($p['comments_count'] ?? 0),
            'link' => preg_match('#^https://www\.instagram\.com/#', (string) ($p['permalink'] ?? '')) ? $p['permalink'] : null, 'video' => ($p['media_type'] ?? '') === 'VIDEO', 'topic' => self::topic((string) ($p['caption'] ?? ''))])->values();
        $month = $posts->where('on', '>=', now()->subDays(30)->toDateString()); $likes = $month->pluck('likes')->filter(fn ($n) => $n !== null)->sort()->values();

        return ['followers' => isset($d['followers_count']) ? (int) $d['followers_count'] : null, 'week' => round($month->count() / 30 * 7, 1), 'usual' => $likes->isEmpty() ? null : (int) $likes->median(), 'best' => $month->whereNotNull('likes')->sortByDesc('likes')->first(), 'posts' => $posts->take(4)->all()];
    }

    /** What a post is about, by plain words in it. Nothing is guessed: no match is no subject. */
    public static function topic(string $words): ?string
    {
        foreach (['before_after' => '/before (and|&|\+|\/|to) ?after|before\s*[\/|➡→]+\s*after/iu', 'offer' => '/\d+ ?% ?off|half price|\bsale\b|discount|\bdeal\b/i', 'battery' => '/batter(y|ies)/i', 'screen' => '/screen|display|lcd|cracked|smashed/i', 'charging' => '/charg(ing|er|e) ?port|won.?t charge|not charging/i',
            'water' => '/water ?damage|liquid|dropped in/i', 'phones' => '/in stock|for sale|pre-?owned|refurb|used (iphone|phone)|new arrival/i', 'price' => '/£ ?\d/', 'tip' => '/\btips?\b|did you know|how to\b/i'] as $k => $r) if (preg_match($r, $words)) return $k;
        return null;
    }

    // ---- The paid search service: any company, off until a key is added ----

    public const SLOT = 'shop_search';

    public static function searchReady(): bool
    {
        return (bool) RaPlatformAccounts::get(self::SLOT, 'api_key') && (bool) RaPlatformAccounts::get(self::SLOT, 'address');
    }

    /**
     * One search. The company's answer is only used to find a shop's own pages; nothing else of it is kept.
     * @return list<string> links
     */
    private static function search(string $words): array
    {
        $get = fn ($f) => (string) RaPlatformAccounts::get(self::SLOT, $f); $key = $get('api_key'); $url = $get('address'); $head = $get('key_name') ?: 'X-API-Key';
        if (!$key || !$url) self::no('Add the address and the key first.', 'search');
        if (RaWebhooks::urlProblem($url) || !preg_match('/^[A-Za-z0-9\-]{2,40}$/D', $head)) self::no('Check the address and the name of the key.', 'search');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST)); $ips = RaWebhooks::publicIps($host); if (!$ips) self::no('That address does not answer.', 'search');
        $full = str_contains($url, '{q}') ? str_replace('{q}', rawurlencode($words), $url) : $url.(str_contains($url, '?') ? '&' : '?').'q='.rawurlencode($words);
        $full = str_replace('{key}', rawurlencode($key), $full); $inUrl = str_contains($url, '{key}');
        $s = self::settings(); DB::table('ra_watch_settings')->where('id', $s->id)->update(['search_month' => now()->format('Y-m'), 'search_used' => $s->search_used + 1]); // counted before asking: a failed search may still cost money
        try { $r = Http::timeout(15)->connectTimeout(5)->acceptJson()->withHeaders($inUrl ? [] : [$head => strcasecmp($head, 'Authorization') === 0 && !str_contains($key, ' ') ? "Bearer $key" : $key])->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["$host:443:$ips[0]"]]])->get($full); }
        catch (\Throwable) { self::no('The search company did not answer.', 'search'); }
        if (!$r->successful() || !is_array($r->json())) self::no('The search company said no ('.$r->status().'). Check the key.', 'search');
        $links = []; $tree = $r->json(); array_walk_recursive($tree, function ($v, $k) use (&$links) { if (is_string($v) && in_array(strtolower((string) $k), ['url', 'link', 'href'], true) && preg_match('#^https://#i', $v)) $links[] = $v; });

        return array_slice(array_values(array_unique($links)), 0, 20);
    }

    public static function testSearch(): int
    {
        if (self::settings()->search_used >= self::settings()->search_limit) self::no('This month\'s limit is used up.', 'search');
        try { $n = count(self::search('phone repair shop Manchester')); } catch (ValidationException $e) { DB::table('ra_watch_settings')->update(['search_problem' => mb_substr($e->getMessage(), 0, 190), 'search_tested_at' => null]); throw $e; }
        DB::table('ra_watch_settings')->update(['search_problem' => null, 'search_tested_at' => now()]);

        return $n;
    }

    /** Looks for new names. Only when the switch is on, a key is saved and the month's limit is not reached. @return int names waiting to be checked */
    public static function find(int $searches = 3): int
    {
        $new = 0; $s = self::settings(); if (!$s->search_on || !self::searchReady()) return 0;
        $towns = ['London', 'Birmingham', 'Manchester', 'Leeds', 'Glasgow', 'Liverpool', 'Sheffield', 'Bristol', 'Edinburgh', 'Leicester', 'Cardiff', 'Belfast', 'Nottingham', 'Newcastle', 'Bradford', 'Hull', 'Wolverhampton', 'Plymouth', 'Derby', 'Southampton'];
        for ($i = 0; $i < $searches; $i++) {
            $s = self::settings(); if ($s->search_used >= $s->search_limit) break;
            $where = $s->looks_for['where']; $where = strcasecmp($where, 'United Kingdom') === 0 ? $towns[($s->search_used + (int) now()->format('n') * 7) % count($towns)] : $where;
            try { $links = self::search($s->looks_for['kind'].' '.$where); } catch (ValidationException $e) { DB::table('ra_watch_settings')->update(['search_problem' => mb_substr($e->getMessage(), 0, 190)]); break; }
            foreach ($links as $l) try { $new += self::fromLink($l) ? 1 : 0; } catch (ValidationException) {}
        }

        return $new;
    }

    /** A page found by search: take the social links from the shop's own website, or the social page itself. */
    private static function fromLink(string $link): bool
    {
        [$ch, $who] = self::link($link); if ($ch !== 'website') return self::adminAdd(0, [$ch => $link], 'search') > 0;
        [$d, $name] = self::socialsOn($who); return $d && self::adminAdd(0, $d + ['website' => $who, 'name' => $name], 'search') > 0;
    }

    /** @return array{0:array<string,string>,1:?string} the social pages a website's front page links to, and the site's own name */
    public static function socialsOn(string $site): array
    {
        $h = (string) parse_url($site, PHP_URL_HOST); $html = null;
        foreach ([$h, "www.$h"] as $host) {
            if (!($ips = RaWebhooks::publicIps($host))) continue;
            try { $r = Http::timeout(10)->connectTimeout(4)->withHeaders(['User-Agent' => 'RepairAgent-Shops/1'])->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["$host:443:$ips[0]"]], 'progress' => function ($t, $got) { if ($got > 3_000_000) throw new \RuntimeException('Too large'); }])->get("https://$host/"); } catch (\Throwable) { continue; }
            if ($r->successful()) { $html = $r->body(); break; }
        }
        if (!$html) return [[], null]; $out = [];
        preg_match_all('#href=["\'](https?://(?:[a-z\-]+\.)?(?:facebook|fb|instagram|tiktok)\.com/[^"\'\s<>]+)#i', $html, $m);
        foreach ($m[1] as $l) { try { [$ch] = self::link(html_entity_decode($l)); $out[$ch] ??= html_entity_decode($l); } catch (ValidationException) {} }
        $name = preg_match('#<meta[^>]+property=["\']og:site_name["\'][^>]+content=["\']([^"\']{2,100})#i', $html, $n) ? html_entity_decode($n[1]) : null;

        return [$out, $name];
    }
}
