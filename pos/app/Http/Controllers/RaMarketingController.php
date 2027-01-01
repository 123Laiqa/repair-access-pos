<?php

namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Services\Marketing\Screens\Screens;
use App\Services\RaMarketing;
use App\Services\Marketing\AdsShopLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/** Marketing Studio screens for shop owners and managers, and Super Admin pricing (competitor gaps batch 2). */
class RaMarketingController extends Controller
{
    private function staff(Request $r, bool $ownerOnly = false): object
    {
        abort_unless(RaMarketing::enabled(), 403, 'Marketing Studio is switched off.');
        $u = $r->user();
        abort_unless($u && $u->ra_status === 'active' && $u->ra_shop_id && in_array($u->ra_role, $ownerOnly ? ['owner'] : ['owner', 'manager'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        if (AdsShopLink::on((int) $u->ra_shop_id)) abort_if($u->ra_support_grant_id, 403);
        return $u;
    }

    private function superAdmin(Request $r): object
    {
        abort_unless(RaMarketing::enabled(), 403, 'Marketing Studio is switched off.');
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return $u;
    }

    public function index(Request $r)
    {
        $u = $this->staff($r);
        abort_if(RaMarketing::adsOn() && !AdsShopLink::canView($u), 403, 'Shop-wide Ads reports require access to every branch.');
        $shop = (int) $u->ra_shop_id;
        if (Screens::on($shop) && !$r->boolean('accounts') && !$r->query('days') && !session('message') && !session('errors')) return redirect()->route('ra.marketing.screens');
        $days = in_array((int) $r->query('days'), [7, 30], true) ? (int) $r->query('days') : 7;
        [$campaigns, $campaignProblem] = RaMarketing::adsCampaigns($shop, $days);
        return view('ra.marketing.index', [
            'campaigns' => $campaigns, 'campaignProblem' => $campaignProblem, 'adsLive' => RaMarketing::adsOn() && RaMarketing::adsClient()->name() === 'google',
            'ads' => RaMarketing::adsOn() ? RaMarketing::adsSummary($shop, $days) : null, 'days' => $days,
            'connections' => RaMarketing::connections($shop), 'adsOn' => RaMarketing::adsOn(), 'socialOn' => RaMarketing::socialOn(),
            'designOn' => RaMarketing::designOn(), 'balance' => RaMarketing::balance($shop), 'isOwner' => $u->ra_role === 'owner',
            'budget' => Schema::hasTable('ra_marketing_ad_budgets') ? DB::table('ra_marketing_ad_budgets')->where('ra_shop_id', $shop)->value('daily_pence') : null,
            'pending' => DB::table('ra_social_posts')->where('ra_shop_id', $shop)->where('status', 'pending')->count(),
        ]);
    }

    /**
     * Google Ads "Control my budget" (design approved 18 Dec 2026): saves the shop's daily spend. Zero means stop all ads.
     * Only the amount is stored and audited here; nothing is sent to Google from this action.
     */
    public function saveBudget(Request $r)
    {
        abort_unless(RaMarketing::adsOn() && Schema::hasTable('ra_marketing_ad_budgets'), 404);
        $u = $this->staff($r, true);
        // This only stores a number. With a real Ads account it must never look as if Google was told.
        abort_if(RaMarketing::adsClient()->name() === 'google', 409, 'Change your budget, or pause your ads, in Google Ads.');
        $shop = (int) $u->ra_shop_id;
        $d = $r->validate(['daily_budget' => ['required', 'numeric', 'min:0', 'max:10000', 'regex:/^\d+(\.\d{1,2})?$/']],
            ['daily_budget.*' => 'Enter a daily budget in pounds, for example 10 or 12.50.']);
        $pence = (int) round(((float) $d['daily_budget']) * 100);
        DB::table('ra_marketing_ad_budgets')->updateOrInsert(['ra_shop_id' => $shop], ['daily_pence' => $pence, 'set_by' => $u->id, 'updated_at' => now(), 'created_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $shop, 'action' => 'marketing.ads_budget_set',
            'details' => json_encode(['daily_pence' => $pence]), 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.marketing')->with('message', $pence === 0
            ? 'Daily budget set to £0. Your Google ads will be stopped.'
            : 'Daily budget saved: £'.number_format($pence / 100, 2).' a day.');
    }

    public function connect(Request $r, string $platform)
    {
        $u = $this->staff($r, true);
        $group = RaMarketing::group($platform);
        if ($group === 'google_ads' && AdsShopLink::on((int) $u->ra_shop_id)) abort_if($u->ra_support_grant_id, 403);
        abort_unless(RaMarketing::groupOn($group), 403);
        if ($group === 'google_ads' && AdsShopLink::on((int) $u->ra_shop_id)) {
            abort_unless(\App\Services\RaGoogleConnect::on() && \App\Services\RaGoogleConnect::ready('ads'), 409);
            $r->session()->forget(AdsShopLink::SESSION);
            return \App\Services\RaGoogleConnect::begin($r, 'ads');
        }
        if ($group === 'google_ads' && \App\Services\RaGoogleConnect::on() && \App\Services\RaGoogleConnect::ready('ads')) return \App\Services\RaGoogleConnect::begin($r, 'ads');
        $state = Str::random(40);
        $r->session()->put('ra_marketing_oauth', ['state' => hash('sha256', $state), 'group' => $group, 'shop' => (int) $u->ra_shop_id, 'user' => $u->id, 'exp' => now()->addMinutes(15)->timestamp, 'chat' => $r->integer('chat') ?: null]);
        $redirect = route('ra.marketing.callback', $group);
        $url = $group === 'google_ads' ? RaMarketing::adsClient()->authUrl($state, $redirect) : RaMarketing::publisher($group)->authUrl($state, $redirect);
        return redirect()->away($url);
    }

    public function callback(Request $r, string $group)
    {
        $u = $this->staff($r, true);
        abort_unless(in_array($group, ['google_ads', 'meta', 'tiktok'], true) && RaMarketing::groupOn($group), 404);
        abort_if($group === 'google_ads' && (AdsShopLink::on((int) $u->ra_shop_id) || (RaMarketing::connections((int) $u->ra_shop_id)->get('google_ads')->ads_auth_context ?? null) === 'direct'), 409);
        $s = $r->session()->pull('ra_marketing_oauth');
        $ok = $s && $s['group'] === $group && $s['shop'] === (int) $u->ra_shop_id && $s['user'] === $u->id && $s['exp'] > now()->timestamp
            && hash_equals($s['state'], hash('sha256', (string) $r->query('state')));
        if (!$ok) return redirect()->route('ra.marketing')->withErrors(['connect' => 'That sign-in link expired. Try connecting again.']);
        if ($r->query('error') || !$r->query('code')) return redirect()->route('ra.marketing')->withErrors(['connect' => 'The sign-in was cancelled.']);
        try {
            $redirect = route('ra.marketing.callback', $group);
            $accounts = $group === 'google_ads' ? ['google_ads' => RaMarketing::adsClient()->exchange((string) $r->query('code'), $redirect)]
                : RaMarketing::publisher($group)->exchange((string) $r->query('code'), $redirect);
            $saved = RaMarketing::storeConnections((int) $u->ra_shop_id, $u->id, $group, $accounts);
        } catch (Throwable $e) {
            return redirect()->route('ra.marketing')->withErrors(['connect' => mb_substr($e->getMessage(), 0, 200)]);
        }
        if ($group === 'google_ads') RaMarketing::syncAds((int) $u->ra_shop_id);
        $names = implode(' and ', array_map(fn ($p) => RaMarketing::PLATFORMS[$p], $saved));
        if ($s['chat'] ?? null) return redirect()->route('ra.agent', ['chat' => $s['chat']]); // started in the Repair Agent chat, which shows the result
        return redirect()->route('ra.marketing')->with('message', "Connected $names.");
    }

    public function disconnect(Request $r, string $platform)
    {
        $u = $this->staff($r, true);
        abort_unless(isset(RaMarketing::PLATFORMS[$platform]), 404);
        RaMarketing::disconnect((int) $u->ra_shop_id, $u->id, $platform);
        return back()->with('message', RaMarketing::PLATFORMS[$platform].' disconnected.');
    }

    public function syncAds(Request $r)
    {
        $u = $this->staff($r);
        abort_unless(AdsShopLink::canView($u), 403);
        abort_unless(RaMarketing::adsOn(), 403);
        [$ok] = RaMarketing::syncAds((int) $u->ra_shop_id);
        return back()->with('message', $ok ? 'Google Ads figures updated.' : 'Google Ads could not be updated. See the message on the card.');
    }

    public function designs(Request $r)
    {
        $u = $this->staff($r);
        abort_unless(RaMarketing::designOn(), 403);
        $shop = (int) $u->ra_shop_id;
        if ($r->isMethod('post')) {
            $d = $r->validate(['product' => 'required|string|max:60', 'prompt' => 'required|string|min:5|max:1000', 'headline' => 'nullable|string|max:120',
                'details_ok' => 'accepted'], ['details_ok.accepted' => 'Check your shop details and tick the box before ordering a design.']);
            // An outside design service (item 9) gets the description only with the shop's consent for this order.
            $provider = (string) DB::table('ra_design_products')->where('key', $d['product'])->value('provider');
            if ($provider !== '' && $provider !== 'fake') {
                $r->validate(['plugin_consent' => 'accepted'], ['plugin_consent.accepted' => 'Tick the box to agree to send your description to the design service.']);
            }
            RaMarketing::createDesign($shop, $u->id, $d['product'], $d['prompt'], $d['headline'] ?? null);
            return redirect()->route('ra.marketing.designs')->with('message', 'Design ordered. It appears below when it is ready.');
        }
        return view('ra.marketing.designs', ['products' => DB::table('ra_design_products')->where('active', true)->orderBy('kind')->orderBy('price_pence')->get(),
            'jobs' => DB::table('ra_design_jobs')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(30)->get(), 'balance' => RaMarketing::balance($shop),
            'details' => $this->publicDetails($shop)]);
    }

    /** The public details a design may show, for the shop to check before ordering. */
    private function publicDetails(int $shop): array
    {
        $s = DB::table('ra_shops')->where('id', $shop)->first();
        $b = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('ra_shops', 'main_branch_id') && $s?->main_branch_id, fn ($q) => $q->orderByRaw('id = ? desc', [$s->main_branch_id]))
            ->orderBy('id')->first();
        $col = fn ($o, $k) => $o && property_exists($o, $k) ? $o->$k : null;

        return ['name' => (string) $col($s, 'name'), 'town' => $col($b, 'city') ?: $col($b, 'town'), 'postcode' => $col($b, 'postcode'),
            'phone' => $col($b, 'phone') ?: $col($s, 'phone'), 'website' => $col($s, 'website_url'), 'logo' => (bool) $col($s, 'logo_path')];
    }

    public function designFile(Request $r, int $id)
    {
        $u = $this->staff($r);
        $job = DB::table('ra_design_jobs')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->where('status', 'done')->first();
        abort_unless($job, 404);
        return $this->file($job, $r->boolean('download'));
    }

    /** Signed, time-limited address that Meta and TikTok fetch the picture or video from. */
    public function publicMedia(Request $r, int $job)
    {
        abort_unless(RaMarketing::enabled(), 404);
        $row = DB::table('ra_design_jobs')->where('id', $job)->where('status', 'done')->first();
        abort_unless($row, 404);
        return $this->file($row, false);
    }

    private function file(object $job, bool $download)
    {
        abort_unless($job->result_path && Storage::disk('local')->exists($job->result_path), 404);
        $name = 'design-'.$job->id.'.'.pathinfo($job->result_path, PATHINFO_EXTENSION);
        return response(Storage::disk('local')->get($job->result_path), 200, [
            'Content-Type' => $job->result_mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=300',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$name.'"',
        ]);
    }

    public function posts(Request $r)
    {
        $u = $this->staff($r);
        abort_unless(RaMarketing::socialOn(), 403);
        $shop = (int) $u->ra_shop_id;
        $branches = RaBranch::availableTo($u)->orderBy('name')->get(['id', 'name']);
        if ($r->isMethod('post')) {
            $d = $r->validate(['caption' => 'required|string|min:3|max:2200', 'targets' => 'required|array|min:1', 'targets.*' => 'string|in:facebook,instagram,tiktok,gbp',
                'design_id' => 'nullable|integer', 'branch_id' => 'nullable|integer', 'publish_after' => 'nullable|date|after:now']);
            if (!empty($d['branch_id'])) abort_unless($branches->contains('id', (int) $d['branch_id']), 403);
            RaMarketing::createPost($u, $shop, $d);
            return redirect()->route('ra.marketing.posts')->with('message', $u->ra_role === 'owner'
                ? 'Post saved. Approve it below to publish.' : 'Post sent to the shop owner for approval.');
        }
        $posts = DB::table('ra_social_posts')->where('ra_shop_id', $shop)->orderByDesc('id')->limit(30)->get();
        $targets = DB::table('ra_social_post_targets')->whereIn('ra_social_post_id', $posts->pluck('id'))->get()->groupBy('ra_social_post_id');
        return view('ra.marketing.posts', ['posts' => $posts, 'targets' => $targets, 'branches' => $branches,
            'designs' => DB::table('ra_design_jobs')->where('ra_shop_id', $shop)->where('status', 'done')->orderByDesc('id')->limit(20)->get(),
            'connections' => RaMarketing::connections($shop)->where('status', 'active'), 'isOwner' => $u->ra_role === 'owner',
            'use' => $r->integer('design') ?: null]);
    }

    public function decide(Request $r, int $id)
    {
        $u = $this->staff($r, true);
        abort_unless(RaMarketing::socialOn(), 403);
        $d = $r->validate(['decision' => 'required|in:approve,reject', 'note' => 'nullable|string|max:255']);
        RaMarketing::decidePost((int) $u->ra_shop_id, $id, $u, $d['decision'] === 'approve', $d['note'] ?? null);
        return back()->with('message', $d['decision'] === 'approve' ? 'Approved. It will be posted at its time.' : 'Post turned down.');
    }

    /* Super Admin */

    public function adminIndex(Request $r)
    {
        $u = $this->superAdmin($r);
        $c = (array) config('ra_marketing');
        $status = [
            'Google Ads' => ($c['google_ads']['provider'] ?? 'fake') === 'google' ? (!in_array('', \App\Services\RaGoogleConnect::client($c['google_ads']['client_id'] ?? null, $c['google_ads']['client_secret'] ?? null), true) ? 'Live keys set' : 'Live, keys missing') : 'Test mode',
            'Facebook and Instagram' => ($c['social']['meta_provider'] ?? 'fake') === 'meta' ? (!empty($c['social']['meta_app_id']) ? 'Live keys set' : 'Live, keys missing') : 'Test mode',
            'TikTok' => ($c['social']['tiktok_provider'] ?? 'fake') === 'tiktok' ? (!empty($c['social']['tiktok_client_key']) ? 'Live keys set' : 'Live, keys missing') : 'Test mode',
            'OpenAI' => !empty($c['design']['openai_key']) ? 'Key set' : 'No key', 'Claude' => !empty($c['design']['anthropic_key']) ? 'Key set' : 'No key',
            'Higgsfield' => !empty($c['design']['higgsfield_key']) ? 'Key set' : 'No key',
        ];
        $shops = DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id', 'name'])
            ->map(function ($s) { $s->balance = RaMarketing::balance($s->id); return $s; });
        $spend = DB::table('ra_design_jobs')->where('status', 'done')->selectRaw('count(*) n, sum(cost_pence) cost, sum(price_pence) price')->first();
        return view('ra.marketing.admin', ['products' => DB::table('ra_design_products')->orderBy('kind')->orderBy('key')->get(), 'status' => $status,
            'shops' => $shops, 'spend' => $spend, 'providers' => RaMarketing::DESIGN_PROVIDERS,
            'adsAgencyRequests' => AdsShopLink::on() ? DB::table('ra_ads_agency_requests as a')->join('ra_shops as s', 's.id', '=', 'a.ra_shop_id')->where('a.status', 'pending')->select('a.id', 'a.customer_id', 's.name', 'a.created_at')->orderBy('a.id')->get() : collect()]);
    }

    public function reviewAdsAgency(Request $r, int $id)
    {
        $u = $this->superAdmin($r);
        abort_unless(AdsShopLink::on() && !$u->ra_support_grant_id, 403);
        AdsShopLink::review($id, (int) $u->id);
        return back()->with('message', 'Review recorded. No Google access has been granted.');
    }

    public function adminProduct(Request $r)
    {
        $u = $this->superAdmin($r);
        $d = $r->validate(['key' => 'required|string|max:60|regex:/^[a-z0-9-]+$/', 'name' => 'required|string|max:120', 'kind' => 'required|in:banner,video',
            'provider' => 'required|in:'.implode(',', array_keys(RaMarketing::DESIGN_PROVIDERS)), 'size' => ['required', 'regex:/^(1080x1080|1080x1350|1080x1920|1200x628|1920x1080)$/'],
            'cost' => 'required|numeric|min:0|max:1000', 'price' => 'required|numeric|min:0|max:1000', 'active' => 'nullable|boolean']);
        RaMarketing::saveProduct($d, $u->id);
        return back()->with('message', 'Design price saved.');
    }

    public function adminCredit(Request $r)
    {
        $u = $this->superAdmin($r);
        $d = $r->validate(['shop_id' => 'required|integer|exists:ra_shops,id', 'amount' => 'required|numeric|min:-10000|max:10000|not_in:0', 'note' => 'required|string|min:3|max:255']);
        DB::transaction(fn () => RaMarketing::adjust((int) $d['shop_id'], (int) round($d['amount'] * 100), $d['amount'] > 0 ? 'grant' : 'adjust',
            ['actor_id' => $u->id, 'note' => $d['note']]));
        return back()->with('message', 'Marketing balance updated.');
    }

    public function listings(Request $r)
    {
        $u = $this->staff($r);
        abort_unless(\App\Services\RaBusinessListings::available(), 404);
        $shop = (int) $u->ra_shop_id;
        if ($r->isMethod('post')) {
            abort_unless($u->ra_role === 'owner', 403);
            $d = $r->validate([
                'directory' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Services\RaBusinessListings::DIRECTORIES))],
                'status' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Services\RaBusinessListings::STATUSES))],
                'listing_url' => ['nullable', 'url:https', 'max:255'],
            ]);
            \App\Services\RaBusinessListings::save($shop, (int) $u->id, $d['directory'], $d['status'], $d['listing_url'] ?? null);
            return redirect()->route('ra.marketing.listings')->with('message', 'Listing saved.');
        }
        return view('ra.marketing.listings', ['rows' => \App\Services\RaBusinessListings::rows($shop), 'town' => \App\Services\RaBusinessListings::town($shop),
            'details' => $this->publicDetails($shop), 'isOwner' => $u->ra_role === 'owner']);
    }
}
