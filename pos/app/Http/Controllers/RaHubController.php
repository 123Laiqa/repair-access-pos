<?php

namespace App\Http\Controllers;

use App\Services\RaCrmPortal;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** POS-03 destinations: Website Management, Marketplace, Customer Services and Free Daily Marketing Tips. */
class RaHubController extends Controller
{
    private function member(Request $r, array $roles): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, $roles, true), 403);
        return $u;
    }

    private static function card(string $title, string $text, ?string $route, array $params = [], ?string $off = null): array
    {
        $ok = $route && Route::has($route) && $off === null;
        return ['title' => $title, 'text' => $ok ? $text : ($off ?? 'Not available yet'), 'url' => $ok ? route($route, $params) : null];
    }

    public function website(Request $r)
    {
        $u = $this->member($r, ['owner']);
        if ($r->query('view') !== 'all' && \App\Services\RaWebsiteSetup::available()) {
            $shop = (int) $u->ra_shop_id;
            // Only the real owner chooses a theme; a support visit goes straight to the steps.
            if (!\App\Services\RaAppWeb::inside() && !$u->ra_support_grant_id && \App\Services\RaWebsiteSetup::needsTheme($shop)
                && !(\App\Support\RaSimpler::on($u) && \App\Services\RaWebsiteSetup::hasWebsite($shop))) return view('ra.website.theme-shop', RaStorefrontThemesController::shopData($r, $shop) + ['first' => true]);
            $steps = \App\Services\RaWebsiteSetup::steps($shop);
            return view('ra.hubs.website_setup', ['steps' => $steps, 'theme' => \App\Services\RaWebsiteSetup::themeFirst() ? \App\Services\RaWebsiteSetup::theme($shop) : null,
                'themeFirst' => \App\Services\RaWebsiteSetup::themeFirst() && !$u->ra_support_grant_id, 'current' => collect($steps)->firstWhere('status', null)['key'] ?? null,
                'finished' => count(array_filter($steps, fn ($s) => $s['status'] !== null))]);
        }
        $cards = [
            self::card('Site settings', 'Logo, favicon, social links, reviews banner and booking-copy emails.', 'ra.website.settings.site'),
            ...(\App\Services\RaStorefrontThemes::enabled() ? [self::card('Themes', 'Choose a Retail or Trade design for your website and preview it with your own shop details.', 'ra.website.themes')] : []),
            self::card('Branches', 'Addresses, opening hours, maps and booking slots for each branch.', 'ra.website.settings.branches'),
            ...(\App\Services\Website\RaWebsiteWidget::available() ? [self::card('Website booking widget', 'Add repair booking and repair tracking to a website you already have, with a short piece of code.', 'ra.website-widget')] : []),
            self::card('Payments', 'Which payment methods customers can use for Buy and Repair.', 'ra.website.settings.payments'),
            self::card('Services & charges', 'Service options, named charges, distance levels, towns and postcode charges.', 'ra.website.settings.services'),
            self::card('Website domains', 'Domain names, website names and each domain’s main branch.', 'ra.website.domains'),
            self::card('Branch repair settings', 'Which repairs each branch offers online and its prices.', 'ra.website.branch_repairs'),
            self::card('Collection and UK delivery', 'Collection and Royal Mail per section, who pays delivery, and Sell to Us by post.', 'ra.website.fulfilment'),
            self::card('Repair booking offers', 'Offers shown during website repair booking.', 'ra.website.repair-offers'),
            self::card('Buy homepage', 'Products in the homepage collections.', 'ra.website.home-sections'),
            ...(\App\Services\RaWebsiteHome::installed() && (\App\Services\RaWebsiteHome::homeEnabled() || \App\Services\RaWebsiteHome::repairModesEnabled())
                ? [self::card('Homepage and repair options', 'Slides and sections for each page, repair option wording, coverage areas and repair payment terms.', 'ra.website.home-content')] : []),
            self::card('Customer emails', 'Confirmation emails customers receive.', 'ra.website.customer-emails'),
            ...(\App\Services\RaGiveaways::available() ? [self::card('Offers & Giveaways', 'Free prize draws with an entry page you can link from your website.', 'ra.giveaways')] : []),
            self::card('Newsletter subscribers', 'Email addresses that signed up on your website, and marketing emails to them.', 'ra.newsletter.index'),
        ];
        return view('ra.hubs.cards', ['title' => 'Website Management', 'intro' => 'Everything that controls your shop website, in one place. Changes apply only to your shop.', 'cards' => $cards,
            'stepsLink' => \App\Services\RaWebsiteSetup::available()]);
    }

    public function websiteStep(Request $r, string $step)
    {
        $u = $this->member($r, ['owner']);
        abort_unless(\App\Services\RaWebsiteSetup::available() && empty($u->ra_support_grant_id), 404);
        \App\Services\RaWebsiteSetup::set((int) $u->ra_shop_id, (int) $u->id, $step, (string) $r->input('action'));
        return redirect()->route('ra.website.hub')->withFragment('step-'.$step);
    }

    public function marketplace(Request $r)
    {
        $u = $this->member($r, ['owner', 'manager']);
        $f = RaShopFeatures::states((int) $u->ra_shop_id);
        $portal = app(RaCrmPortal::class)->configured();
        $growth = ($f['growth-centre']['enabled'] ?? false) && $u->ra_role === 'owner' && !\App\Services\RaAppWeb::inside(); // not in the phone app
        $cards = [
            self::card('Buy Parts & Accessories', 'Wholesale parts and accessories from approved suppliers.', 'ra.wholesale.catalogue.browse', [], $f['retail-wholesale']['enabled'] ? null : 'Wholesale marketplace is switched off in Plugins'),
            self::card('Buy Phones', 'Wholesale phones from approved sellers.', 'ra.wholesale.marketplace.home', [], $f['retail-wholesale']['enabled'] ? null : 'Wholesale marketplace is switched off in Plugins'),
            self::card('Book Trade Repair', 'Send a repair to an approved trade repair provider.', 'ra.trade.directory', [], ($f['retail-trade']['enabled'] && $u->ra_role === 'owner') ? null : 'Trade repairs are switched off or need the shop owner'),
            $growth
                ? self::card('Website Services', 'Website changes, fixes and SEO, with AI, Human or AI + Human plans.', 'ra.growth', ['tab' => 'website'])
                : self::card('Website & Marketing Services', 'Websites, marketing and support from Soft Access, and your requests.', 'ra.business', [], $portal ? null : 'Not connected yet — contact Soft Access to switch on your services portal'),
            $growth
                ? self::card('Marketing Services', 'Google Ads, social media, banners and videos, with AI, Human or AI + Human plans.', 'ra.growth', ['tab' => 'marketing'])
                : null,
        ];
        $cards = array_values(array_filter($cards));
        return view('ra.hubs.cards', ['title' => 'Marketplace', 'intro' => 'Buy stock, book trade repairs and request website and marketing services. Wholesale purchases are kept separate from your retail sales.', 'cards' => $cards]);
    }

    public function customerServices(Request $r)
    {
        $u = $this->member($r, ['owner', 'manager', 'cashier', 'technician', 'staff']);
        $portal = app(RaCrmPortal::class)->configured() && in_array($u->ra_role, ['owner', 'manager'], true);
        $cards = [
            self::card('Chat with AI', '', null, [], 'Coming soon: the free help chat is being piloted with the Soft Access office first.'),
            self::card('Raise a Ticket', 'Ask Soft Access for help: website/development, POS support, marketing or billing.', $portal ? 'ra.business' : 'ra.support', $portal ? [] : []),
            self::card('My Tickets', 'Your tickets and the latest replies.', $portal ? 'ra.business' : 'ra.support'),
        ];
        if (config('ra_customer_services.one_entry')) {
            // One entry point (item 1): the pages that used to sit in the sidebar, with the same access checks.
            $mgr = in_array($u->ra_role, ['owner', 'manager'], true);
            if ($mgr && !$portal) $cards[] = self::card('Support', 'Your support requests to Soft Access.', 'ra.support');
            if ($portal) $cards[] = self::card('My Business Services', 'Website, marketing and support work from Soft Access, and your approvals.', 'ra.business');
            if (in_array($u->ra_role, ['owner', 'manager', 'cashier'], true)) {
                $cards[] = self::card('Customer Complaints', 'Log and follow up complaints from your customers.', 'ra.w111.complaints.index');
                $cards[] = self::card('Complaint Notifications', 'Updates on complaints that need a reply.', 'ra.w116.notifications.index');
            }
            if ($mgr && !$u->ra_support_grant_id) $cards[] = self::card('Support Access', 'Let Soft Access support see your POS for a limited time, and end it.', 'ra.support_access');
            if (\App\Services\RaLiveSupport::enabled() && \App\Services\RaLiveSupport::canShare($u)) $cards[] = self::card('Live help', 'Share your screen with Soft Access support while you talk.', 'ra.live_support');
            if (\App\Services\RaHelpGuides::available()) $cards[] = self::card('Help guides', 'Step-by-step guides for the features in your POS.', 'ra.help');
            if (\App\Services\RaBrowserAssist::canHelp($u) && !\App\Services\RaBrowserAssist::isSuperAdmin($u)) $cards[] = self::card('Browser assist', 'Help a customer in their own Chrome browser, with their permission.', 'ra.browser_assist');
        }
        return view('ra.hubs.cards', ['title' => 'Customer Services', 'intro' => 'Get help from Soft Access. Your tickets are tied to your shop and only people at your shop can see them.', 'cards' => $cards]);
    }

    public function tips(Request $r)
    {
        $u = $this->member($r, ['owner', 'manager']);
        $portal = app(RaCrmPortal::class);
        $res = $portal->configured() ? $portal->get($u, 'tips') : ['ok' => false, 'data' => null, 'error' => 'not_configured', 'stale' => false, 'synced_at' => null];
        // Marketing idea filters. Branch choices are only the branches this person may use.
        $branchQuery = \Illuminate\Support\Facades\DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', true)->whereNull('deleted_at');
        if ($u->ra_role !== 'owner') {
            $branchQuery->whereIn('id', \Illuminate\Support\Facades\DB::table('ra_branch_user')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->select('ra_branch_id'));
        }
        $branches = $branchQuery->orderBy('name')->get(['id', 'name']);
        $filters = $r->validate(['topic' => 'nullable|string|max:60', 'channel' => 'nullable|string|max:30|regex:/^[a-z_]+$/',
            'branch_id' => 'nullable|integer']);
        abort_if(!empty($filters['branch_id']) && !$branches->contains('id', (int) $filters['branch_id']), 403, 'Branch access denied.');
        $all = \App\Support\RaTipFilters::permitted(collect($res['ok'] ? ($res['data'] ?? []) : [])->filter(fn ($t) => is_array($t))->values(),
            $branches->pluck('id')->map(fn ($id) => (int) $id)->all());
        $shown = \App\Support\RaTipFilters::apply($all, $filters);
        $active = array_filter($filters, fn ($v) => $v !== null && $v !== '');
        if ($r->expectsJson()) {
            return response()->json(['ok' => $res['ok'], 'filters' => $active, 'options' => \App\Support\RaTipFilters::options($all),
                'tips' => $shown->values(), 'total' => $all->count()]);
        }
        $own = \App\Services\Grow\Grow::for('tips', $u);
        return view('ra.hubs.tips', ['ours' => $own ? \App\Services\Grow\Tips::daily() : null, 'google' => $own ? \App\Services\Grow\Tips::google($u) : [], 'res' => $res, 'tips' => $shown, 'allCount' => $all->count(), 'filters' => $active,
            'options' => \App\Support\RaTipFilters::options($all), 'branches' => $branches]);
    }

    /** Delivery Methods card hub (off until config ra_delivery_hub.enabled). */
    public function delivery(Request $r)
    {
        abort_unless((bool) config('ra_delivery_hub.enabled'), 404);
        $u = $this->member($r, ['owner', 'manager']);
        $states = RaShopFeatures::states((int) $u->ra_shop_id);
        $cards = [];
        foreach (\App\Support\RaDeliveryMethods::CARDS as $slug => $c) {
            if (!in_array($u->ra_role, $c['roles'], true)) continue;
            $feature = $c['feature'];
            $on = $feature ? ($states[$feature]['enabled'] ?? false) : ($c['needs'] ? ($states[$c['needs']]['enabled'] ?? false) : true);
            $off = null;
            if (!$on) $off = $feature ? 'Switched off. Turn it on to use it.' : 'Needs your shop website switched on in Plugins.';
            $cards[] = self::card($c['title'], $c['text'], $c['route'], [], $off) + ['slug' => $slug, 'icon' => $c['icon'],
                'feature' => $feature, 'on' => $on,
                // Only the owner switches features, and only ones the plan includes. Core cards have no switch.
                'toggle' => $feature && $u->ra_role === 'owner' && ($states[$feature]['entitled'] ?? false),
                'paused_by' => $feature ? ($states[$feature]['paused_by'] ?? []) : []];
        }
        return view('ra.hubs.delivery', ['cards' => $cards]);
    }

    public function deliveryGuide(Request $r, string $slug)
    {
        abort_unless((bool) config('ra_delivery_hub.enabled'), 404);
        $this->member($r, ['owner', 'manager']);
        $card = \App\Support\RaDeliveryMethods::CARDS[$slug] ?? null;
        abort_unless($card, 404);
        return view('ra.hubs.delivery_guide', ['card' => $card]);
    }
}
