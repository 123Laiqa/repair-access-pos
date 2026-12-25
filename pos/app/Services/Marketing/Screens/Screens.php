<?php

namespace App\Services\Marketing\Screens;

use App\Models\User;
use App\Services\{RaGbpApi, RaGiveaways, RaMarketing, RaSeoListings, RaSms};
use App\Services\Insights\RaGoogleInsights;
use App\Services\WhatsApp\{RaWhatsAppNumbers, RaWhatsAppPromos};
use App\Support\{RaRetailFeatureMap, RaShopFeatures};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Route, Schema};

/**
 * The marketing screens. Every figure is one the POS has really saved; what a channel has not given stays empty.
 * Nothing here spends, posts or sends.
 */
final class Screens
{
    /** key => [name, icon] in menu order. */
    public const CHANNELS = [
        'google_ads' => ['Google Ads', 'look'], 'bing_ads' => ['Bing Ads', 'screen'], 'google_profile' => ['Google profile', 'shop'], 'seo' => ['Website and SEO', 'globe'],
        'facebook' => ['Facebook', 'people'], 'instagram' => ['Instagram', 'camera'], 'tiktok' => ['TikTok', 'clip2'], 'snapchat' => ['Snapchat', 'clock'],
        'whatsapp' => ['WhatsApp', 'chat'], 'email' => ['Email and texts', 'mail'], 'listings' => ['Business listings', 'list'],
    ];

    public static function on(int $shop): bool
    {
        $s = trim((string) config('ra_marketing.screens'));
        if ($shop < 1 || !($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true))) return false;
        static $yes = false; // only a yes is remembered
        return $yes = $yes || Schema::hasTable('ra_marketing_reminders');
    }

    /** Owners and managers, as for the rest of Marketing. */
    public static function for(?User $u): bool
    {
        return $u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true) && self::on((int) $u->ra_shop_id);
    }

    /** The Marketing menu: Summary, the channels and the reminders. "Off" sits beside a channel that is not switched on. */
    public static function menu(User $u): array
    {
        $shop = (int) $u->ra_shop_id;
        $out = [['key' => 'summary', 'label' => 'Summary', 'icon' => 'grid', 'url' => route('ra.marketing.screens', [], false), 'off' => false]];
        foreach (self::CHANNELS as $k => [$name, $icon]) if (Route::has('ra.marketing.screens.channel') && in_array($k, self::BUILT, true)) $out[] = ['key' => $k, 'label' => $name, 'icon' => $icon, 'url' => route('ra.marketing.screens.channel', $k, false), 'off' => !self::state($shop, $k)['on']];
        if ($u->ra_role === 'owner') $out[] = ['key' => 'reminders', 'label' => "Eva's reminders", 'icon' => 'bell', 'url' => route('ra.marketing.reminders', [], false), 'off' => false];
        return $out;
    }

    /** Channels whose own page exists; the rest open the page the POS already has for them. */
    public const BUILT = [];

    /** Where "Open" goes for a channel, when this shop can open it. */
    public static function link(User $u, string $k): ?string
    {
        if (in_array($k, self::BUILT, true)) return route('ra.marketing.screens.channel', $k, false);
        $name = ['google_ads' => 'ra.marketing.campaigns', 'google_profile' => 'ra.seo.google', 'seo' => 'ra.seo.insights', 'facebook' => 'ra.marketing.posts', 'instagram' => 'ra.marketing.posts', 'tiktok' => 'ra.marketing.posts',
            'whatsapp' => 'ra.whatsapp.promos', 'email' => 'ra.newsletter.index', 'listings' => 'ra.seo.listings'][$k] ?? null;
        if (!$name || !Route::has($name) || (in_array($name, ['ra.marketing.campaigns', 'ra.newsletter.index'], true) && $u->ra_role !== 'owner')) return null;
        if ($name === 'ra.marketing.posts' && !RaMarketing::socialOn()) return null;
        if ($name === 'ra.marketing.campaigns' && !\App\Services\Marketing\RaAdsCampaigns::on()) return null;
        $url = route($name, [], false); $f = RaRetailFeatureMap::key($url);
        return $f === null || RaShopFeatures::allows((int) $u->ra_shop_id, $f) ? $url : null;
    }

    // ---- How each channel stands ----

    /** A real connection. The made-up test provider never counts outside a test copy. */
    public static function connection(int $shop, string $platform): ?object
    {
        $c = DB::table('ra_marketing_connections')->where('ra_shop_id', $shop)->where('platform', $platform)->where('status', 'active')->first();
        return $c && ($c->provider !== 'fake' || app()->environment('local', 'testing')) ? $c : null;
    }

    /** @return array{on:bool, tone:string, text:string} */
    public static function state(int $shop, string $k): array
    {
        $yes = fn ($t) => ['on' => true, 'tone' => 'ok', 'text' => $t]; $wait = fn ($t) => ['on' => true, 'tone' => 'wait', 'text' => $t]; $no = fn ($t = 'Not connected') => ['on' => false, 'tone' => 'off', 'text' => $t];
        switch ($k) {
            case 'google_ads':
                if (!($c = self::connection($shop, 'google_ads'))) return $no();
                if ($c->last_error) return $wait('Needs a look');
                return DB::table('ra_google_ads_daily')->where('ra_shop_id', $shop)->where('day', '>=', now()->subDays(3)->toDateString())->where('impressions', '>', 0)->exists() ? $yes('Running') : $wait('No ads running');
            case 'facebook': case 'instagram': return self::connection($shop, $k) ? $yes('Posting on') : $no();
            case 'tiktok': return self::connection($shop, $k) ? $wait('Private posts') : $no();
            case 'google_profile': return RaGbpApi::connected($shop) ? $yes('Connected') : $no();
            case 'seo': return ($c = RaGoogleInsights::connection($shop)) && ($c->ga_property || $c->sc_site) ? $yes('Reads results') : $no();
            case 'whatsapp': return RaWhatsAppNumbers::number($shop) ? $yes('Sending on') : $no();
            case 'email':
                $sms = RaSms::available() && RaSms::settings($shop)->enabled;
                $mail = Schema::hasTable('ra_newsletter_campaigns') && DB::table('ra_newsletter_campaigns')->where('ra_shop_id', $shop)->where('sent', '>', 0)->exists();
                return $sms || $mail ? $yes($sms && $mail ? 'Both used' : ($sms ? 'Texts on' : 'Email used')) : $no('Switched off');
            case 'listings':
                $n = self::listed($shop); $all = count(RaSeoListings::DIRECTORIES);
                return $n >= $all ? $yes("$n of $all live") : ['on' => true, 'tone' => $n ? 'wait' : 'off', 'text' => "$n of $all live"];
        }
        return $no(); // Bing Ads and Snapchat can't be connected yet
    }

    /** The most places any one branch is live on. */
    private static function listed(int $shop): int
    {
        return (int) DB::table('ra_seo_listings')->where('ra_shop_id', $shop)->where('kind', 'directory')->where('status', 'live')->whereIn('name', array_keys(RaSeoListings::DIRECTORIES))->groupBy('ra_branch_id')->selectRaw('COUNT(DISTINCT name) n')->pluck('n')->max();
    }

    /** What a channel itself reported for these days: spent pence, seen, taps. Null is "it has not told us". */
    public static function reported(int $shop, string $k, string $from, string $to): array
    {
        if ($k === 'google_ads' && self::connection($shop, 'google_ads')) {
            $r = DB::table('ra_google_ads_daily')->where('ra_shop_id', $shop)->whereBetween('day', [$from, $to])->selectRaw('COUNT(*) n, SUM(cost_micros) c, SUM(impressions) i, SUM(clicks) k')->first();
            return $r->n ? ['spent' => (int) round($r->c / 10000), 'seen' => (int) $r->i, 'taps' => (int) $r->k] : ['spent' => null, 'seen' => null, 'taps' => null];
        }
        return ['spent' => null, 'seen' => null, 'taps' => null];
    }

    // ---- The Summary ----

    public static function summary(int $shop, array $branches, string $from, string $to): array
    {
        $jobs = JobChannels::jobs($shop, $branches, $from, $to)->groupBy('channel');
        $rows = []; $spent = 0; $taps = null;
        foreach (self::CHANNELS as $k => [$name, $icon]) {
            $rep = self::reported($shop, $k, $from, $to); $spent += (int) $rep['spent']; if ($rep['taps'] !== null) $taps += $rep['taps'];
            $rows[$k] = ['name' => $name, 'icon' => $icon, 'state' => self::state($shop, $k)] + $rep + JobChannels::sum($jobs[$k] ?? collect(), (int) $rep['spent']);
            $rows[$k]['spent'] = $rep['spent'];
            if ($rows[$k]['spent'] === null && in_array($k, ['google_profile', 'seo', 'facebook', 'instagram', 'tiktok', 'listings'], true) && $rows[$k]['state']['on']) $rows[$k]['free'] = true;
        }
        // Said at the counter: Google or Bing, but nobody can tell the advert from the free listing.
        foreach (['google' => 'look', 'bing' => 'screen'] as $k => $icon) if (isset($jobs[$k])) $rows[$k] = ['name' => JobChannels::name($k), 'icon' => $icon, 'state' => ['on' => true, 'tone' => 'off', 'text' => 'Asked at the counter'], 'spent' => null, 'seen' => null, 'taps' => null] + JobChannels::sum($jobs[$k], 0);
        return ['rows' => $rows, 'total' => JobChannels::sum($jobs->flatten(1), $spent), 'taps' => $taps];
    }

    /** Paid jobs with a marketing channel, by the week they were booked, for the last eight weeks. */
    public static function weeks(int $shop, array $branches): array
    {
        $mon = CarbonImmutable::now('Europe/London')->startOfWeek();
        $jobs = JobChannels::jobs($shop, $branches, $mon->subWeeks(7)->toDateString(), $mon->addDays(6)->toDateString())->filter(fn ($j) => $j->paid > 0)
            ->countBy(fn ($j) => CarbonImmutable::parse($j->created_at)->tz('Europe/London')->startOfWeek()->toDateString());
        return array_map(fn ($i) => ['day' => $mon->subWeeks($i)->format('j M'), 'n' => (int) ($jobs[$mon->subWeeks($i)->toDateString()] ?? 0), 'now' => $i === 0], range(7, 0));
    }

    /** Things that wait for the owner's yes. Each opens the page where the yes is given. */
    public static function needsYes(User $u): array
    {
        if ($u->ra_role !== 'owner') return [];
        $shop = (int) $u->ra_shop_id; $out = [];
        $add = function (int $n, string $one, string $many, string $more, string $icon, string $button, string $route) use (&$out) { if ($n && Route::has($route)) $out[] = ['title' => $n === 1 ? $one : sprintf($many, $n), 'more' => $more, 'icon' => $icon, 'button' => $button, 'url' => route($route, [], false)]; };
        if (RaMarketing::socialOn()) $add(DB::table('ra_social_posts')->where('ra_shop_id', $shop)->where('status', 'pending')->count(), 'Post to your pages', '%d posts for your pages', 'Nothing goes out until you say yes', 'people', 'See the posts', 'ra.marketing.posts');
        $add(DB::table('ra_gbp_posts')->where('ra_shop_id', $shop)->where('status', 'pending')->count(), 'Post on your Google profile', '%d posts for your Google profile', 'Nothing goes out until you say yes', 'shop', 'See the posts', 'ra.seo.posts');
        if (\App\Services\Marketing\RaAdsCampaigns::on()) $add(DB::table('ra_google_ads_campaigns')->where('ra_shop_id', $shop)->where('status', 'draft')->count(), 'A Google advert is ready', '%d Google adverts are ready', 'It spends nothing until you start it', 'look', 'See the advert', 'ra.marketing.campaigns');
        if (RaWhatsAppPromos::enabled()) $add(DB::table('ra_whatsapp_promos')->where('ra_shop_id', $shop)->where('status', 'draft')->count(), 'A WhatsApp offer is ready', '%d WhatsApp offers are ready', 'It goes to nobody until you say yes', 'chat', 'See the offer', 'ra.whatsapp.promos');
        return $out;
    }

    /** The next seven UK days and what goes out on each. Posts still waiting for a yes say so. */
    public static function posts(int $shop, array $branches): array
    {
        $day = CarbonImmutable::now('Europe/London')->startOfDay(); $out = [];
        foreach (range(0, 6) as $i) $out[$day->addDays($i)->toDateString()] = ['label' => $day->addDays($i)->format('D j'), 'posts' => []];
        foreach (DB::table('ra_social_posts')->where('ra_shop_id', $shop)->where(fn ($q) => $q->whereNull('ra_branch_id')->orWhereIn('ra_branch_id', $branches))->whereIn('status', ['pending', 'approved'])->whereNotNull('publish_after')
            ->where('publish_after', '>=', $day->utc())->where('publish_after', '<', $day->addDays(7)->utc())->orderBy('publish_after')->limit(50)->get() as $p) {
            $d = CarbonImmutable::parse($p->publish_after)->tz('Europe/London')->toDateString();
            foreach ((array) json_decode($p->targets, true) as $t) if (isset($out[$d])) $out[$d]['posts'][] = ['where' => self::CHANNELS[$t][0] ?? 'Google profile', 'what' => mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $p->caption)), 0, 34, '…'), 'waiting' => $p->status === 'pending'];
        }
        return $out;
    }

    /** What the shop lets Google Ads spend over these days: the budgets of the adverts it made here. */
    public static function budget(int $shop, string $from, string $to): ?array
    {
        $day = (int) DB::table('ra_google_ads_campaigns')->where('ra_shop_id', $shop)->where('status', 'on')->sum('daily_pence');
        if (!$day) return null;
        $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
        return ['spent' => (int) self::reported($shop, 'google_ads', $from, $to)['spent'], 'most' => (int) ($day * $days), 'day' => $day];
    }

    public static function giveaway(int $shop): ?array
    {
        if (!RaGiveaways::available()) return null;
        $g = DB::table('ra_giveaways')->where('ra_shop_id', $shop)->where('status', 'open')->where('ends_at', '>', now())->orderBy('ends_at')->first();
        return $g ? ['title' => $g->title, 'entries' => DB::table('ra_giveaway_entries')->where('ra_giveaway_id', $g->id)->count(), 'ends' => CarbonImmutable::parse($g->ends_at)->tz('Europe/London')->format('j M')] : null;
    }

    /** One plain tip from the shop's own figures, only when the figures support it. */
    public static function tip(array $sum, Collection $told): ?string
    {
        if ($told->isNotEmpty()) return $told->count().' '.($told->count() === 1 ? 'customer is' : 'customers are').' not matched to a job yet. Match them and your profit will be right.';
        if ($sum['total']['left_out']) return $sum['total']['left_out'].' paid '.($sum['total']['left_out'] === 1 ? 'job has' : 'jobs have').' no cost saved, so the profit leaves '.($sum['total']['left_out'] === 1 ? 'it' : 'them').' out. Add what the parts cost and they will count.';
        $best = collect($sum['rows'])->filter(fn ($r) => $r['jobs'] >= 3)->sortByDesc('profit')->first();
        return $best && $best['profit'] > 0 ? $best['name'].' has brought you the most profit in these days: '.self::pounds($best['profit']).' from '.$best['jobs'].' paid jobs.' : null;
    }

    public static function pounds(int $pence): string
    {
        return ($pence < 0 ? '−' : '').'£'.(abs($pence) % 100 ? number_format(abs($pence) / 100, 2) : number_format(abs($pence) / 100));
    }
}
