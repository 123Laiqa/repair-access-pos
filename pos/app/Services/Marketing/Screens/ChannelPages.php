<?php

namespace App\Services\Marketing\Screens;

use App\Models\User;
use App\Services\{RaCustomerRecords, RaGbp, RaMarketing, RaNewsletter, RaSms};
use App\Services\Insights\RaGoogleInsights;
use App\Services\Marketing\RaAdsCampaigns;
use App\Services\WhatsApp\{RaWhatsAppNumbers, RaWhatsAppPromos};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Route, Schema};

/**
 * Each channel's own page, as blocks for one view. A figure nobody gave us shows as a dash, and what a channel can't
 * tell us yet is named once at the bottom. Nothing here spends, posts or sends: buttons open the page where that is decided.
 */
final class ChannelPages
{
    private array $b = [];
    private array $later = [];

    private function __construct(private User $u, private int $shop, private string $k, private array $branches, private string $from, private string $to) {}

    /** @return array{sub:string, strip:array, figs:array, warn:?string, blocks:array, later:array, tip:?array, main:?array, sample:bool} */
    public static function build(User $u, string $k, array $branches, string $from, string $to): array
    {
        $p = new self($u, (int) $u->ra_shop_id, $k, $branches, $from, $to);
        $jobs = JobChannels::jobs($p->shop, $branches, $from, $to, $k); $spent = Screens::reported($p->shop, $k, $from, $to)['spent'];
        $sum = JobChannels::sum($jobs, (int) $spent);
        $out = $p->{lcfirst(str_replace('_', '', ucwords($k, '_')))}($sum, $jobs, $spent);
        return $out + ['strip' => [], 'figs' => [], 'warn' => null, 'tip' => null, 'main' => null, 'sample' => false, 'blocks' => $p->b, 'later' => $p->later];
    }

    // ---- Small helpers ----

    private function owner(): bool { return $this->u->ra_role === 'owner'; }
    private static function n(?int $n): string { return $n === null ? '–' : number_format($n); }
    private static function day(mixed $d, string $f = 'j M'): string { return CarbonImmutable::parse($d)->tz('Europe/London')->format($f); }
    private function add(string $t, array $d): void { $this->b[] = ['t' => $t] + $d; }
    private function pair(array $a, array $b, bool $long = false): void { $this->b[] = ['t' => 'pair', 'long' => $long, 'of' => [$a, $b]]; }
    private function url(string $name, mixed $p = []): ?string { return Route::has($name) ? route($name, $p, false) : null; }
    private function jobsFig(array $sum): array { return ['Jobs done', self::n($sum['jobs']), $sum['waiting'] ? $sum['waiting'].' more not paid yet' : 'Marked in your POS']; }
    private function sumBlock(array $sum, ?int $spent, string $title): void { $this->add('sum', ['title' => $title, 'sum' => $sum, 'spent' => $spent, 'free' => $spent === null, 'ads' => $this->k === 'google_ads']); }

    private function jobsBlock($jobs, array $sum, ?int $spent): void
    {
        $open = JobChannels::open($this->shop, $this->branches)->where('channel', $this->k)->count();
        $this->add('jobs', ['jobs' => $jobs->take(5), 'all' => $jobs->count(), 'each' => $spent && $sum['jobs'] ? (int) round($spent / $sum['jobs']) : null, 'open' => $open]);
    }

    // ---- Google Ads and Bing Ads ----

    private function googleAds(array $sum, $jobs, ?int $spent): array
    {
        $c = Screens::connection($this->shop, 'google_ads'); $rep = Screens::reported($this->shop, 'google_ads', $this->from, $this->to); $d = $c ? ChannelData::ads($this->shop, $this->from, $this->to) : null;
        $url = $this->owner() && RaAdsCampaigns::on() ? $this->url('ra.marketing.campaigns') : null; $types = $d['types'] ?? null;
        $of = fn (string $w) => $types === null ? null : (int) collect($types)->filter(fn ($n, $k) => str_contains($k, $w))->sum();
        $calls = $of('CALL'); $ways = $of('DIRECTIONS'); $on = DB::table('ra_google_ads_campaigns')->where('ra_shop_id', $this->shop)->where('status', 'on')->count();
        if (!$c) $this->add('slip', ['title' => 'Connect Google Ads', 'text' => 'Sign in with Google and the POS reads your adverts every morning. It can\'t spend anything on its own.', 'yes' => 'Not connected', 'more' => 'You sign in on Google\'s own page.', 'buttons' => $this->owner() ? [['Connect', $this->url('ra.marketing')]] : []]);
        $this->sumBlock($sum, $c ? $spent : null, 'Did your ads pay for themselves?');
        $towns = $d['towns'] ?? null; $dev = $d['devices'] ?? null; $names = ['MOBILE' => 'Phone', 'DESKTOP' => 'Computer', 'TABLET' => 'Tablet'];
        $devices = $dev === null ? null : collect($dev)->mapWithKeys(fn ($n, $k) => [$names[$k] ?? 'Other' => 0])->map(fn ($x, $name) => collect($dev)->filter(fn ($n, $k) => ($names[$k] ?? 'Other') === $name)->sum())->all();
        $left = ['t' => 'bars', 'title' => 'Where the clicks come from', 'sub' => $towns ? self::n(array_sum($towns)).' clicks, by town' : '', 'rows' => $towns ? array_slice($towns, 0, 7, true) : null, 'then' => 'What they were using', 'rows2' => $devices, 'foot' => 'From Google Ads. Google gives towns, not home addresses.'];
        if ($d && ($towns || $devices || !empty($d['hours']))) $this->pair($left, self::heat($d['hours'] ?? null)); elseif ($c) $this->later[] = 'towns, phones or computers, and the busiest hours (Google hasn\'t sent these yet)';
        $live = DB::table('ra_google_ads_campaigns')->where('ra_shop_id', $this->shop)->whereIn('ra_branch_id', $this->branches)->whereIn('status', ['on', 'paused', 'draft'])->orderByDesc('id')->limit(6)->get();
        if ($live->isNotEmpty()) $this->add('table', ['title' => 'Your adverts', 'sub' => 'Changed only after your yes', 'head' => ['Advert', 'How it stands', 'Area', 'Most a day', ''], 'rows' => $live->map(function ($a) { $s = json_decode($a->spec, true) ?: [];
            return [RaAdsCampaigns::KINDS[$a->kind]['name'] ?? 'Advert', ['on' => 'Running', 'paused' => 'Stopped', 'draft' => 'Needs your yes'][$a->status], isset($s['miles']) ? $s['miles'].' miles' : '–', Screens::pounds((int) $a->daily_pence), $this->owner() && RaAdsCampaigns::on() ? ['Open', $this->url('ra.marketing.campaigns.show', $a->id)] : '']; })->all(), 'foot' => '']);
        $this->jobsBlock($jobs, $sum, $spent); $this->callsBlock();
        $this->later[] = 'the map, and towns you could add';
        return ['sub' => 'Every call and visit', 'main' => $url ? ['Control my budget', $url, 'pound'] : null,
            'strip' => [[$c ? 'ok' : 'off', 'Your account', $c ? 'Connected' : 'Not connected'], [$c && !$c->last_error ? 'ok' : 'off', 'Reads your results', $c ? ($c->last_error ? 'Needs a look' : 'Every morning') : 'Not yet'], ['wait', 'Changing your ads', 'Only after your yes'], [$c ? 'ok' : 'off', 'Last checked', $c ? self::day($c->updated_at, 'j M, g:i A') : '–']],
            'warn' => $c?->last_error,
            'figs' => [['Ads running', self::n($on), 'Made in this POS'], ['Spent', $spent === null ? '–' : Screens::pounds($spent), $spent && $rep['taps'] ? 'About '.Screens::pounds((int) round($spent / $rep['taps'])).' a click' : ''], ['Calls', self::n($calls), 'Tapped to call you'], ['Get directions', self::n($ways), 'Asked the way'],
                ['Website visits', $types === null ? '–' : self::n(array_sum($types) - $calls - $ways), 'Opened your site'], $this->jobsFig($sum)],
            'tip' => $this->owner() && $spent && $sum['jobs'] >= 3 ? ['Each paid job from Google Ads cost you about '.Screens::pounds((int) round($spent / $sum['jobs'])).' in adverts.', null] : null];
    }

    /** Clicks by weekday and two-hour block. */
    private static function heat(?array $hours): array
    {
        $days = ['MONDAY' => 'Mon', 'TUESDAY' => 'Tue', 'WEDNESDAY' => 'Wed', 'THURSDAY' => 'Thu', 'FRIDAY' => 'Fri', 'SATURDAY' => 'Sat', 'SUNDAY' => 'Sun']; $grid = array_fill_keys(array_values($days), array_fill_keys(range(0, 22, 2), 0));
        foreach ($hours ?? [] as $k => $n) { [$d, $h] = explode(':', $k) + [1 => 0]; if (isset($days[$d])) $grid[$days[$d]][intdiv((int) $h, 2) * 2] += $n; }
        $most = max(array_map('max', $grid)); $best = '';
        $name = fn (int $h) => CarbonImmutable::createFromTime($h % 24)->format('g A');
        foreach ($grid as $d => $row) foreach ($row as $h => $n) if ($most && $n === $most && $best === '') $best = array_search($d, array_map(fn ($x) => $x, $days), true);
        $at = $best ? array_search($most, $grid[$days[$best]], true) : 0;
        // The quiet night hours are left out unless somebody clicked then.
        $cols = array_values(array_filter(range(0, 22, 2), fn ($h) => ($h >= 6 && $h <= 20) || array_sum(array_column($grid, $h)) > 0));
        return ['t' => 'heat', 'title' => 'When the clicks came in', 'sub' => $best ? 'Busiest time: '.ucfirst(strtolower($best)).', '.$name($at).' to '.$name($at + 2) : '', 'grid' => $hours ? $grid : null, 'cols' => array_map(fn ($h) => [$h, $name($h)], $cols), 'most' => $most, 'foot' => "From Google Ads, in your ad account's time"];
    }

    private function callsBlock(): void
    {
        [$a, $z] = JobChannels::between($this->from, $this->to);
        $q = DB::table('ra_marketing_contacts')->where('ra_shop_id', $this->shop)->where('channel', $this->k)->where(fn ($q) => $q->whereNull('ra_branch_id')->orWhereIn('ra_branch_id', $this->branches))->where('happened_at', '>=', $a)->where('happened_at', '<', $z);
        $q = \App\Services\Marketing\AdsShopLink::scopeContacts($q, $this->shop, $this->branches);
        $all = (clone $q)->count(); if (!$all) return;
        $say = ['job' => 'Done', 'no_job' => 'Came, no job', 'nobody' => 'Nobody came'];
        $this->add('table', ['title' => $this->k === 'google_ads' ? 'Calls from your ads' : 'Messages', 'sub' => $all > 10 ? "The 10 newest of $all" : '', 'head' => ['When', 'Town', 'Length', 'Who', 'What happened'], 'rows' => $q->orderByDesc('happened_at')->limit(10)->get()->map(fn ($c) => [self::day($c->happened_at, 'j M, g:i A'), $c->place ?: '–',
            $c->seconds === null ? '–' : intdiv($c->seconds, 60).'m '.sprintf('%02d', $c->seconds % 60).'s', $c->who ?: 'Not given', $c->outcome ? $say[$c->outcome].($c->ra_repair_id ? ', job '.$c->ra_repair_id : '') : 'Waiting for your staff'])->all(), 'foot' => $this->k === 'google_ads' ? "Google gives the time and length of a call, not the caller's number." : '']);
    }

    private function bingAds(array $sum, $jobs, ?int $spent): array
    {
        $this->add('steps', ['title' => 'Copy your Google adverts to Bing', 'sub' => 'How it will work when it opens', 'steps' => [['We copy them', 'Your words, your phone number and your area'], ['They arrive stopped', 'Nothing shows on Bing, and nothing is spent'], ['You pick a Bing budget', "It's separate. Changing Google never changes it"], ['You say yes', 'Only then do your ads start']],
            'yes' => 'Not ready to connect', 'more' => 'Microsoft has to approve us first. This page will show a Connect button when it does.']);
        if ($jobs->isNotEmpty()) $this->jobsBlock($jobs, $sum, null);
        return ['sub' => 'Your adverts on Bing search', 'strip' => [['off', 'Your account', 'Not connected'], ['off', 'Your Bing budget', 'None'], ['wait', 'Our approval from Microsoft', 'Not asked yet']],
            'figs' => [['Ads running', '–', ''], ['Spent', '–', ''], ['Calls', '–', ''], ['Website visits', '–', ''], $this->jobsFig($sum)], 'tip' => ["Bing is the search on most new Windows computers. It's worth it if you repair laptops.", null]];
    }

    // ---- Google profile ----

    private function googleProfile(array $sum, $jobs, ?int $spent): array
    {
        $on = Screens::state($this->shop, 'google_profile')['on']; $places = ChannelData::places($this->shop, $this->branches);
        $d = $places->isEmpty() ? null : ChannelData::profile($this->shop, $this->branches, $this->from, $this->to);
        $views = $d === null ? null : array_sum(array_map(fn ($m) => array_sum($d[$m] ?? []), array_slice(\App\Services\RaGbpApi::RESULTS, 0, 4))); $of = fn ($m) => $d === null ? null : array_sum($d[$m] ?? []);
        $branch = \App\Http\Controllers\RaGbpController::branchesFor($this->u, $this->shop)->only($this->branches)->first(); $first = null;
        if (!$on) $this->add('slip', ['title' => 'Connect your Google profile', 'text' => 'See who looked you up, called you or asked the way, and answer your reviews here.', 'yes' => 'Not connected', 'more' => "You sign in on Google's own page.", 'buttons' => $this->owner() ? [['Connect', $this->url('ra.seo.google')]] : []]);
        elseif ($places->isEmpty()) $this->add('slip', ['title' => 'Choose your shop on Google', 'text' => 'Google is connected, but we don\'t know which place on Google is this branch.', 'yes' => 'One step left', 'more' => 'Pick it from your list.', 'buttons' => $this->owner() ? [['Choose my shop', $this->url('ra.seo.google')]] : []]);
        if ($branch) {
            $ctx = RaGbp::context($this->shop, $branch, \App\Http\Controllers\RaSeoSettingsController::hosts($this->shop)); $c = RaGbp::completeness($branch, RaGbp::profile($this->shop, (int) $branch->id), $ctx); $items = collect($c['items']); $todo = $items->where('done', false);
            $first = $todo->sortByDesc('weight')->first(); $open = $this->url('ra.seo.google', ['branch' => $branch->id]);
            $checks = ['t' => 'checks', 'title' => 'Is your profile complete?', 'sub' => $items->where('done', true)->count().' of '.$items->count().' parts done', 'rows' => $todo->sortByDesc('weight')->take(5)->map(fn ($i) => ['wait', $i['label'], $i['fix'], 'Do it', $open])->values()->all() ?: [['ok', 'Everything is done', '', null, null]], 'foot' => 'Checked against your POS details'];
            $months = $d === null ? null : collect(array_slice(\App\Services\RaGbpApi::RESULTS, 0, 4))->flatMap(fn ($m) => collect($d[$m] ?? [])->map(fn ($n, $day) => [$day, $n])->values())->groupBy(fn ($x) => CarbonImmutable::parse($x[0])->startOfWeek()->format('j M'))->map(fn ($g) => $g->sum(1))->map(fn ($n, $k) => [$k, $n])->values()->take(-8)->values()->all();
            $views === null ? $this->b[] = $checks : $this->pair(['t' => 'cols', 'title' => 'Views each week', 'sub' => 'People who saw your profile', 'cols' => $months, 'foot' => 'From Google. It can be a few days behind.'], $checks);
        }
        if ($r = ChannelData::reviews($this->shop, $this->branches)) $this->add('reviews', ['average' => $r['average'], 'total' => $r['total'], 'wait' => array_slice(array_values(array_filter($r['reviews'], fn ($x) => !$x['answered'])), 0, 5), 'branch' => $r['place']->ra_branch_id, 'phone' => (string) ($branch->landline ?? $branch->mobile ?? ''), 'can' => $this->owner()]);
        elseif ($on) $this->later[] = 'your reviews';
        if ($d !== null) {
            $m = fn ($x) => array_sum($d['BUSINESS_IMPRESSIONS_'.$x] ?? []); $typed = ChannelData::typed($this->shop, $this->branches, CarbonImmutable::parse($this->to)->subMonthNoOverflow()->format('Y-m'));
            $this->pair(['t' => 'bars', 'title' => 'What people typed to find you', 'sub' => CarbonImmutable::parse($this->to)->subMonthNoOverflow()->format('F'), 'rows' => $typed ? array_slice(array_filter($typed), 0, 6, true) : null, 'foot' => 'From Google. Small numbers are hidden by Google.'],
                ['t' => 'bars', 'title' => 'Where they saw you', 'sub' => self::n($views).' views', 'rows' => ['Search, on a phone' => $m('MOBILE_SEARCH'), 'Maps, on a phone' => $m('MOBILE_MAPS'), 'Search, computer' => $m('DESKTOP_SEARCH'), 'Maps, computer' => $m('DESKTOP_MAPS')], 'foot' => 'From Google']);
        } elseif ($on) $this->later[] = 'views, calls and directions (Google hasn\'t sent these yet)';
        if ($jobs->isNotEmpty()) { $this->sumBlock($sum, null, 'What your profile brought in'); $this->jobsBlock($jobs, $sum, null); }
        $last = DB::table('ra_gbp_posts')->where('ra_shop_id', $this->shop)->whereIn('ra_branch_id', $this->branches)->whereNotNull('google_sent_at')->max('google_sent_at');
        return ['sub' => 'What people see when they look you up on Google', 'main' => $this->url('ra.seo.posts') ? ['Write a post', $this->url('ra.seo.posts'), 'clip2'] : null,
            'strip' => [[$on ? 'ok' : 'off', 'Your account', $on ? 'Connected' : 'Not connected'], [$d !== null ? 'ok' : 'off', 'Reads your results', $d !== null ? 'Yes' : 'Not yet'], [$on ? 'ok' : 'off', 'Posting', $on ? 'On, after your yes' : 'Off'], [$last ? 'ok' : 'off', 'Last post', $last ? self::day($last) : 'None yet']],
            'figs' => [['Views', self::n($views), 'Saw your profile'], ['Calls', self::n($of('CALL_CLICKS')), 'Tapped to call you'], ['Get directions', self::n($of('BUSINESS_DIRECTION_REQUESTS')), 'Asked the way'], ['Website visits', self::n($of('WEBSITE_CLICKS')), 'Opened your site'], $this->jobsFig($sum)],
            'tip' => $first ? ['Do this next: '.lcfirst($first['label']).'. '.$first['fix'], ['Do it', $this->url('ra.seo.google', ['branch' => $branch->id])]] : null];
    }

    // ---- Website and SEO ----

    private function seo(array $sum, $jobs, ?int $spent): array
    {
        $c = RaGoogleInsights::enabled() ? RaGoogleInsights::connection($this->shop) : null; $d = ChannelData::searches($this->shop, $this->from, $this->to); $open = $this->url('ra.seo.insights');
        if (!$c || !$c->sc_site) $this->add('slip', ['title' => 'Connect Google Search Console', 'text' => 'It\'s free, and it shows what people typed before they opened your website.', 'yes' => 'Not connected', 'more' => "You sign in on Google's own page.", 'buttons' => $this->owner() ? [['Connect', $open]] : []]);
        if ($d) {
            $up = collect($d['queries'])->filter(fn ($q) => $q[2] !== null && $q[1] < $q[2])->count(); $down = collect($d['queries'])->filter(fn ($q) => $q[2] !== null && $q[1] > $q[2])->count();
            $names = ['GBR' => 'United Kingdom', 'IRL' => 'Ireland', 'USA' => 'United States', 'IND' => 'India', 'PAK' => 'Pakistan', 'FRA' => 'France', 'DEU' => 'Germany', 'ESP' => 'Spain', 'POL' => 'Poland'];
            $this->pair(['t' => 'table', 'title' => 'Where you come up in search', 'sub' => 'Your usual place on Google. Lower is better.', 'head' => ['Search', 'Now', 'Before', 'Visits'], 'rows' => array_map(fn ($q) => [$q[0], (string) $q[1], $q[2] === null ? 'Not shown' : (string) $q[2], self::n($q[3])], $d['queries']), 'foot' => $d['queries'] ? "$up went up and $down went down. From Google Search Console." : 'Google has no searches for these days.'],
                ['t' => 'bars', 'title' => 'Which countries', 'sub' => self::n($d['clicks']).' visits from search', 'rows' => collect($d['countries'])->mapWithKeys(fn ($n, $k) => [$names[$k] ?? $k => $n])->all(), 'foot' => 'From Google Search Console'], true);
        } elseif ($c?->sc_site) $this->later[] = 'your searches (Google hasn\'t sent these yet)';
        $pages = DB::table('ra_frontend_sites')->where('ra_shop_id', $this->shop)->where('status', 'active')->exists(); $set = \App\Services\RaSeo::installed() ? \App\Services\RaSeo::settings($this->shop) : null;
        $rows = [[$pages ? 'ok' : 'wait', $pages ? 'Your website is on the POS' : 'Your website isn\'t on the POS yet', $pages ? 'Prices and stock stay the same as your till' : 'Choose a theme and go live', $pages ? null : 'Open', $this->owner() && Route::has('ra.website.themes') ? $this->url('ra.website.themes') : null],
            [($set->enabled ?? false) ? 'ok' : 'wait', ($set->enabled ?? false) ? 'Google can read your titles and prices' : 'Titles for Google are off', 'Names, prices and opening hours', ($set->enabled ?? false) ? null : 'Turn on', $this->url('ra.seo.index')]];
        $n = DB::table('ra_repair_services')->where('ra_shop_id', $this->shop)->where('is_active', 1)->where('publish_website', 1)->count(); $rows[] = [$n ? 'ok' : 'wait', $n ? self::n($n).' repair prices on your website' : 'No repair prices on your website', 'People search for these', null, null];
        // The owner's own prices for the plans. Nothing can be bought here yet.
        $this->pair(['t' => 'checks', 'title' => 'Health of your website', 'sub' => '', 'rows' => $rows, 'foot' => 'From your POS'], ['t' => 'checks', 'title' => 'SEO plans', 'sub' => 'Not on sale yet, so nothing can be charged', 'rows' => [['off', 'Basic SEO, £10 a month', 'Website check each week, titles, fixes and a monthly report', null, null], ['off', 'Full SEO, £20 a month', 'Everything in Basic, new pages, local links and listings', null, null], ['off', 'AI answers', 'Price not set yet', null, null]], 'foot' => '']);
        if ($jobs->isNotEmpty()) { $this->sumBlock($sum, null, 'What your website brought in'); $this->jobsBlock($jobs, $sum, null); }
        $this->later[] = 'Bing results, broken links, sites that link to you, and whether AI helpers mention you';
        return ['sub' => 'How people find your website on Google', 'sample' => (bool) ($d['sample'] ?? false), 'main' => $open ? ['See all visits', $open, 'globe'] : null,
            'strip' => [[$c?->sc_site ? 'ok' : 'off', 'Google Search Console', $c?->sc_site ? 'Connected' : 'Not connected'], [$c?->ga_property ? 'ok' : 'off', 'Google Analytics', $c?->ga_property ? 'Connected' : 'Not connected'], ['off', 'Bing Webmaster Tools', 'Not yet'], ['wait', 'Changing your website', 'After your yes']],
            'figs' => [['Shown in search', self::n($d['impressions'] ?? null), 'On Google'], ['Visits from search', self::n($d['clicks'] ?? null), 'On Google'], ['Usual place', isset($d['position']) ? (string) $d['position'] : '–', 'Lower is better'], $this->jobsFig($sum)], 'tip' => null];
    }

    // ---- Facebook, Instagram and TikTok ----

    private function facebook(array $sum, $jobs, ?int $spent): array { return $this->social($sum, $jobs, 'Your page, your posts and your local groups', ['People reached', 'Likes and comments', 'Taps', 'Page followers']); }
    private function instagram(array $sum, $jobs, ?int $spent): array { return $this->social($sum, $jobs, 'Photos, short videos and stories', ['People reached', 'Likes, comments, saves', 'Taps on your profile', 'Followers']); }
    private function tiktok(array $sum, $jobs, ?int $spent): array { return $this->social($sum, $jobs, 'Short videos from your workbench', ['Video views', 'Likes', 'Comments and shares', 'Website visits']); }

    private function social(array $sum, $jobs, string $sub, array $blank): array
    {
        $name = Screens::CHANNELS[$this->k][0]; $c = Screens::connection($this->shop, $this->k); $can = RaMarketing::socialOn(); $write = $can ? $this->url('ra.marketing.posts') : null;
        if (!$c) $this->add('slip', ['title' => "Connect $name", 'text' => 'Write a post once and send it to every page you have. Nothing goes out until you say yes.', 'yes' => 'Not connected', 'more' => $can ? "You sign in on $name's own page." : 'Connecting isn\'t open yet. This page will show a button when it is.', 'buttons' => $can && $this->owner() ? [['Connect', $this->url('ra.marketing')]] : []]);
        $here = fn ($q) => $q->where('ra_shop_id', $this->shop)->where(fn ($q) => $q->whereNull('ra_branch_id')->orWhereIn('ra_branch_id', $this->branches))->where('targets', 'like', '%"'.$this->k.'"%');
        $next = $here(DB::table('ra_social_posts'))->where('status', 'pending')->orderByRaw('publish_after is null')->orderBy('publish_after')->first();
        if ($next) $this->add('slip', ['title' => 'Your next post', 'text' => mb_strimwidth($next->caption, 0, 400, '…'), 'yes' => $this->owner() ? 'Needs your yes' : 'Waiting for the owner', 'more' => $next->publish_after ? 'Goes out '.self::day($next->publish_after, 'D j M, g A') : 'Goes out when you say yes', 'buttons' => $write ? [['See the post', $write]] : []]);
        if ($sum['jobs'] || $jobs->isNotEmpty()) $this->sumBlock($sum, null, "What $name brought in");
        $state = ['pending' => 'Needs a yes', 'approved' => 'Going out', 'publishing' => 'Going out', 'done' => 'Posted', 'partly' => 'Partly posted', 'failed' => 'Didn\'t post', 'rejected' => 'Turned down'];
        $posts = $here(DB::table('ra_social_posts'))->orderByDesc('id')->limit(5)->get();
        if ($posts->isNotEmpty()) $this->add('table', ['title' => 'Your newest posts', 'sub' => '', 'head' => ['Post', 'When', 'How it stands'], 'rows' => $posts->map(fn ($p) => [mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $p->caption)), 0, 60, '…'), self::day($p->publish_after ?: $p->created_at), $state[$p->status] ?? $p->status])->all(), 'foot' => '']);
        if ($this->k !== 'facebook' && !\App\Services\RaAppWeb::inside() && \App\Services\Videos\RaVideos::on($this->shop) && ($v = $this->url('ra.videos'))) $this->add('cards', ['title' => 'Video ideas for this week', 'sub' => 'Film on your phone. The POS adds your logo, the words and an ending.', 'cards' => collect(config('ra_videos.templates'))->reject(fn ($t) => $t['soon'] ?? false)->map(fn ($t) => ['clip2', $t['name'], $t['about'] ?? '', 'Use this idea', $v])->values()->all(), 'foot' => 'Free. Paid AI video stays off.']);
        if ($jobs->isNotEmpty()) $this->jobsBlock($jobs, $sum, null); $this->callsBlock();
        if ($this->k !== 'tiktok') $this->places($name);
        if ($c) $this->later[] = "how many people saw your posts ($name hasn't given us this yet)";
        return ['sub' => $sub, 'main' => $write ? [$this->k === 'tiktok' ? 'Add a video' : 'Write a post', $write, 'camera'] : null, 'warn' => $this->k === 'tiktok' && $c ? 'Videos sent from the POS stay private until TikTok approves our app. Until then, open TikTok and change each one to Everyone.' : $c?->last_error,
            'strip' => [[$c ? 'ok' : 'off', 'Your account', $c ? mb_strimwidth((string) $c->account_name, 0, 40, '…') : 'Not connected'], ['off', 'Reads your results', 'Not yet'], [$c ? ($this->k === 'tiktok' ? 'wait' : 'ok') : 'off', 'Posting', $c ? ($this->k === 'tiktok' ? 'Private for now' : 'On, after your yes') : 'Off']],
            'figs' => [...array_map(fn ($b) => [$b, '–', ''], $blank), $this->jobsFig($sum)], 'tip' => ['Before and after photos are easy to make. Take one at the counter today.', $write ? ['Make a post', $write] : null]];
    }

    /** The shop's own list: Facebook groups it has joined, or local pages to follow. No app may post into groups or follow for you. */
    private function places(string $name): void
    {
        $kind = $this->k === 'facebook' ? 'group' : 'follow';
        $say = DB::table('ra_social_posts')->where('ra_shop_id', $this->shop)->whereIn('status', ['approved', 'publishing', 'done', 'partly'])->orderByDesc('id')->value('caption');
        $this->add('places', ['kind' => $kind, 'title' => $kind === 'group' ? 'Share in local groups' : 'Local people and shops to follow', 'sub' => $kind === 'group' ? "Facebook doesn't let any app post into groups. We copy the words and open the group. You paste them and press Post." : "Instagram doesn't let an app follow people for you, so you tap Follow yourself.",
            'say' => (string) $say, 'rows' => DB::table('ra_marketing_places')->where('ra_shop_id', $this->shop)->where('kind', $kind)->orderBy('name')->limit(60)->get()]);
    }

    private function snapchat(array $sum, $jobs, ?int $spent): array
    {
        $this->add('steps', ['title' => 'Get your shop on Snapchat', 'sub' => "You can set up your side now, so you're ready on the day.", 'steps' => [['Make a business account', "Free, on Snapchat's own site. You accept their terms yourself."], ['Switch on your public profile', 'This is the page anyone can see, with your logo and address.'], ['Connect it here', 'Once Snapchat has approved us.'], ['Say yes to your first post', 'You can use the same clips you make for TikTok and Instagram.']],
            'yes' => 'Not ready to connect', 'more' => 'Snapchat has to approve our app first. This page will show a Connect button when it does.']);
        $this->add('cards', ['title' => "What you'll be able to post", 'sub' => '', 'cards' => [['clock', 'Story', "Gone after 24 hours. Good for today's offer or a quiet afternoon.", null, null], ['clip2', 'Spotlight', "Shown to people who don't follow you yet. Good for repair clips.", null, null], ['camera', 'Saved story', 'Stays on your profile. Good for prices, opening hours and reviews.', null, null]], 'foot' => '']);
        return ['sub' => 'Quick daily clips for younger customers', 'strip' => [['off', 'Your account', 'Not connected'], ['off', 'Posting', 'Not yet'], ['wait', 'Our approval from Snapchat', 'Not asked yet']], 'figs' => [['Story views', '–', ''], ['Spotlight views', '–', ''], ['Followers', '–', ''], ['Website visits', '–', ''], $this->jobsFig($sum)],
            'tip' => ["Is it worth it? If you sell cases and chargers to students, yes. If your customers aren't on Snapchat, do Google first.", null]];
    }

    // ---- WhatsApp, email and texts ----

    /** Customers who said yes on a channel and can still be reached there. */
    private function saidYes(string $channel): int
    {
        $rec = app(RaCustomerRecords::class); if (!isset(RaCustomerRecords::channels()[$channel])) return 0;
        return DB::table('ra_customer_record_events')->where('ra_shop_id', $this->shop)->where('channel', $channel)->where('decision', 'granted')->distinct()->limit(3000)->pluck('ra_customer_id')->filter(fn ($id) => (bool) $rec->marketingContact($this->shop, (int) $id, $channel))->count();
    }

    private function whatsapp(array $sum, $jobs, ?int $spent): array
    {
        $num = RaWhatsAppNumbers::number($this->shop); $offers = RaWhatsAppPromos::enabled() ? $this->url('ra.whatsapp.promos') : null; [$a, $z] = JobChannels::between($this->from, $this->to);
        $yes = count(RaWhatsAppPromos::audience($this->shop)); $m = fn () => DB::table('ra_whatsapp_messages')->where('ra_shop_id', $this->shop)->where('created_at', '>=', $a)->where('created_at', '<', $z);
        if (!$num) $this->add('slip', ['title' => 'Connect your WhatsApp number', 'text' => 'Customers message your own number, and your staff answer in the POS.', 'yes' => 'Not connected', 'more' => 'You connect it on WhatsApp\'s own page.', 'buttons' => $this->owner() ? [['Connect', $this->url('ra.whatsapp')]] : []]);
        $draft = DB::table('ra_whatsapp_promos')->where('ra_shop_id', $this->shop)->where('status', 'draft')->orderByDesc('id')->first();
        if ($draft && $offers) $this->add('slip', ['title' => $draft->title, 'text' => mb_strimwidth((string) $draft->offer, 0, 400, '…'), 'yes' => $this->owner() ? 'Needs your yes' : 'Waiting for the owner', 'more' => "$yes ".($yes === 1 ? 'person' : 'people').' said yes to offers. It goes to nobody until you say yes.', 'buttons' => [['Read it first', $this->url('ra.whatsapp.promos.show', $draft->id)]]]);
        $last = DB::table('ra_whatsapp_promos')->where('ra_shop_id', $this->shop)->whereNotNull('approved_at')->orderByDesc('approved_at')->first();
        $people = DB::table('ra_customers')->where('ra_shop_id', $this->shop)->whereNull('erased_at')->whereNull('merged_into_id')->count(); $asked = DB::table('ra_customer_record_events')->where('ra_shop_id', $this->shop)->where('channel', 'marketing_whatsapp')->distinct()->count('ra_customer_id');
        $list = ['t' => 'bars', 'title' => 'Your list', 'sub' => 'Who can get offers', 'rows' => ['Said yes' => $yes, 'Not asked yet' => max(0, $people - $asked), 'Said no or stop' => max(0, $asked - $yes)], 'say' => 'Ask at the till: “Can we send you offers on WhatsApp?” The box is never ticked for them.', 'foot' => 'From your POS customers'];
        if ($last) $this->pair(['t' => 'bars', 'title' => 'How the last offer went', 'sub' => '“'.$last->title.'”, '.self::day($last->approved_at), 'rows' => ['Sent' => (int) $last->sent, 'Left out' => (int) $last->skipped, 'Didn\'t send' => (int) $last->failed], 'foot' => 'Left out: people who said stop after you approved it.'], $list);
        else $this->b[] = $list;
        $wait = $num ? RaWhatsAppNumbers::threads($this->shop)->filter(fn ($t) => $t->last->direction === 'in' && CarbonImmutable::parse($t->last->created_at)->gt(now()->subDays(7)))->take(6) : collect();
        if ($wait->isNotEmpty()) $this->add('table', ['title' => 'Waiting for an answer', 'sub' => "Replies within 24 hours of a customer's message are free.", 'head' => ['Who', 'What they asked', 'When', ''], 'rows' => $wait->map(fn ($t) => [$t->name ?: $t->phone, mb_strimwidth((string) $t->last->body, 0, 70, '…'), CarbonImmutable::parse($t->last->created_at)->diffForHumans(), ['Answer', $this->url('ra.whatsapp.thread', $t->phone)]])->values()->all(), 'foot' => '']);
        if ($jobs->isNotEmpty()) { $this->sumBlock($sum, null, 'What WhatsApp brought in'); $this->jobsBlock($jobs, $sum, null); }
        if ($last) $this->later[] = 'who read an offer';
        $none = max(0, $people - $asked);
        return ['sub' => 'Offers and replies, only to customers who said yes', 'main' => $offers ? ['Write an offer', $offers, 'chat'] : null,
            'strip' => [[$num ? 'ok' : 'off', 'Your number', $num ? (string) $num->display_phone : 'Not connected'], [$num ? 'ok' : 'off', 'Replies come to', $num ? 'Your POS' : '–'], [$num && $offers ? 'ok' : 'off', 'Sending offers', $num && $offers ? 'On, after your yes' : 'Off']],
            'figs' => [['Said yes to offers', self::n($yes), ''], ['Messages sent', $num ? self::n($m()->where('direction', 'out')->count()) : '–', ''], ['Messages from customers', $num ? self::n($m()->where('direction', 'in')->count()) : '–', ''], ['Spent', '–', 'WhatsApp bills you itself'], $this->jobsFig($sum)],
            'tip' => $none ? [self::n($none).' '.($none === 1 ? 'customer has' : 'customers have').' never been asked about offers. Ask a few people a day at the till.', null] : null];
    }

    private function email(array $sum, $jobs, ?int $spent): array
    {
        [$a, $z] = JobChannels::between($this->from, $this->to); $mailOn = RaNewsletter::enabled() && RaNewsletter::sendEnabled(); $smsOn = RaSms::available() && RaSms::settings($this->shop)->enabled;
        $list = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $this->shop)->where('status', 'subscribed')->count(); $texts = $this->saidYes('marketing_sms'); $mail = $this->owner() ? $this->url('ra.newsletter.index') : null; $sms = $this->url('ra.sms');
        $camps = DB::table('ra_newsletter_campaigns')->where('ra_shop_id', $this->shop)->orderByDesc('id')->limit(6)->get(); $sent = (int) DB::table('ra_newsletter_campaigns')->where('ra_shop_id', $this->shop)->where('created_at', '>=', $a)->where('created_at', '<', $z)->sum('sent');
        $out = DB::table('ra_sms_outbox')->where('ra_shop_id', $this->shop)->where('channel', 'sms')->whereNotNull('sent_at')->where('created_at', '>=', $a)->where('created_at', '<', $z)->count();
        $this->add('cards', ['title' => 'Two ways to write to your customers', 'sub' => '', 'cards' => [['mail', 'Email', 'Best for longer news and pictures. Every email has a stop link.', $mail ? 'Open email' : null, $mail], ['chat', 'Texts', 'Best for short, urgent news. Now used for repair updates, not offers.', $sms ? 'Open texts' : null, $sms]], 'foot' => '']);
        if ($camps->isNotEmpty()) $this->add('table', ['title' => 'Emails you sent', 'sub' => '', 'head' => ['Email', 'When', 'Sent to', "Didn't send"], 'rows' => $camps->map(fn ($c) => [mb_strimwidth($c->subject, 0, 60, '…'), self::day($c->created_at), self::n((int) $c->sent), self::n((int) $c->failed)])->all(), 'foot' => '']);
        $six = now()->subMonths(6); $gone = DB::table('ra_customers as c')->where('c.ra_shop_id', $this->shop)->whereNull('c.erased_at')->whereNull('c.merged_into_id')->where('c.created_at', '<', $six)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_repairs as r')->whereColumn('r.ra_customer_id', 'c.id')->where('r.created_at', '>=', $six))->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_sales as s')->whereColumn('s.ra_customer_id', 'c.id')->where('s.created_at', '>=', $six));
        $this->add('table', ['title' => 'Who you could write to', 'sub' => 'Only people who said yes', 'head' => ['Group', 'Email', 'Text'], 'rows' => [['Everyone who said yes', self::n($list), self::n($texts)]], 'foot' => self::n($gone->count())." customers haven't been in for 6 months. Only those who said yes can be written to."]);
        if ($jobs->isNotEmpty()) { $this->sumBlock($sum, null, 'What it brought in'); $this->jobsBlock($jobs, $sum, null); }
        $this->later[] = 'who opened an email or tapped a link';
        return ['sub' => 'News and offers to customers who said yes', 'strip' => [[$mailOn ? 'ok' : 'off', 'Email', $mailOn ? 'On' : 'Switched off'], [$smsOn ? 'ok' : 'off', 'Texts', $smsOn ? 'On' : 'Switched off'], [$list ? 'ok' : 'off', 'Your customer list', $list ? 'Ready' : 'Nobody yet']],
            'figs' => [['Email list', self::n($list), 'Said yes'], ['Emails sent', self::n($sent), ''], ['Texts sent', self::n($out), 'Repair updates'], $this->jobsFig($sum)], 'tip' => $list ? null : ['Nobody has joined your email list yet. The sign-up box is at the bottom of your website.', null]];
    }
}
