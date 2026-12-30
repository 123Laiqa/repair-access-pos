<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Website Management as a few guided steps (owner, 18 Dec 2026): instead of every setting at once, the shop follows
 * the steps in order and may skip the optional ones (newsletter, giveaways, booking widget...). Every page stays
 * reachable from "All settings". Progress is per shop; nothing here changes a website setting itself.
 */
final class RaWebsiteSetup
{
    public static function available(): bool
    {
        return (bool) config('ra_website_setup.enabled', true) && Schema::hasTable('ra_website_setup_steps');
    }

    /** Website Management starts with the theme store. */
    public static function themeFirst(): bool
    {
        return self::available() && (bool) config('ra_website_setup.theme_first') && RaThemeStore::enabled();
    }

    public static function hasWebsite(int $shop): bool
    {
        return Schema::hasTable('ra_storefront_domains') && DB::table('ra_storefront_domains')->where('ra_shop_id', $shop)->exists();
    }

    /** The shop's theme: what its theme site shows, else what it chose. ['name', 'slug', 'version', 'taken'] or null. */
    public static function theme(int $shop): ?array
    {
        $site = DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->where('status', 'installed')->first();
        $c = RaStorefrontThemes::choice($shop);
        [$slug, $version] = match (true) {
            (bool) $site => [$site->theme_slug, $site->version], !empty($c?->draft_theme) => [$c->draft_theme, $c->draft_version],
            !empty($c?->published_theme) => [$c->published_theme, $c->published_version], default => [null, null],
        };
        if (!$slug) return null;
        $owner = RaThemeShop::ownerOf((string) $slug);
        return ['slug' => (string) $slug, 'version' => (string) $version, 'name' => RaStorefrontThemes::find((string) $slug, (string) $version)['name'] ?? (string) $slug,
            'taken' => $owner !== null && $owner !== $shop];
    }

    /** True until the shop has a theme, or has said it is keeping the design it already has. */
    public static function needsTheme(int $shop): bool
    {
        return self::themeFirst() && !self::theme($shop)
            && !DB::table('ra_website_setup_steps')->where('ra_shop_id', $shop)->where('step', 'design')->exists();
    }

    /** Choosing is free and comes first; buying is the last step. Once a shop owns a design, the store's own buttons take over. */
    public static function choosing(int $shop): bool
    {
        return self::themeFirst() && !RaThemeStore::ownedSlugs($shop);
    }

    /** The last step: put the chosen theme on the shop's website, paying first if anything is owed. */
    private static function goLiveStep(int $shop): ?array
    {
        if (!self::themeFirst()) return null;
        $t = self::theme($shop);
        if (!$t) return null;
        if (RaThemeStore::active($shop) !== null) {
            if (RaWebsiteLive::enabled()) {
                $l = RaWebsiteLive::state($shop);
                $done = $l['connected'] && $l['same'];
                return ['golive', 'Go live', $done ? '“'.$t['name'].'” is live on '.$l['domain'].'.' : 'Check your preview, then put “'.$t['name'].'” on your main website.', false,
                    [['label' => $done ? 'Open' : 'Go live', 'url' => route('ra.website.themes.golive')]], $done, false];
            }
            return ['golive', 'Go live', 'Your theme is on your Repair Access web address.', false, [RaThemeGoLive::enabled()
                ? ['label' => 'Use my own domain', 'url' => route('ra.website.themes.golive')] : ['label' => 'See my theme', 'url' => route('ra.website.themes')]], true, false];
        }
        $change = ['label' => 'Choose another theme', 'url' => route('ra.website.themes')];
        $full = RaStorefrontThemes::find($t['slug'], $t['version']);
        if ($t['taken'] || !$full) return ['golive', 'Go live', 'Another shop now has “'.$t['name'].'”. Please choose another theme.', false, [$change], false, false];
        $q = RaThemeStore::quote($shop, $full);
        if (RaWebsiteLive::enabled() && RaWebsiteLive::free($q)) {
            return ['golive', 'Go live', 'Check your preview, then put “'.$t['name'].'” on your main website. There is nothing to pay.', false,
                [['label' => 'Check and go live', 'url' => route('ra.website.themes.golive')]], false, false];
        }
        $open = ['label' => $q['total'] ? 'Check and pay' : 'Go live', 'url' => route('ra.website.themes.use', [$t['slug'], $t['version']])];
        if ($q['kind'] === 'unavailable') return ['golive', 'Go live', 'This theme has no price yet. Please choose another one.', false, [$change], false, false];
        if (!$q['total']) return ['golive', 'Go live', 'You have a website licence, so there is nothing to pay for this theme.', false, [$open], false, false];
        $price = '£'.number_format($q['total'] / 100, 2);
        return RaThemeStore::purchasesClosed()
            ? ['golive', 'Pay and go live', 'One payment of '.$price.'. Payment isn’t open yet. You can finish the other steps now.', false, [['label' => 'See the price'] + $open], false, false]
            : ['golive', 'Pay and go live', 'One payment of '.$price.'. Your theme then goes on your Repair Access web address.', false, [$open], false, false];
    }

    /** @return list<array{key:string,title:string,text:string,optional:bool,links:list<array{label:string,url:string}>,auto:bool}> */
    public static function steps(int $shop): array
    {
        $link = fn (string $label, string $route, bool $when = true) => $when && Route::has($route) ? ['label' => $label, 'url' => route($route)] : null;
        $hasDomain = self::hasWebsite($shop);
        $first = self::themeFirst();
        $defs = [
            // First on the owner's word (22 Dec 2026): pick the look, then fill in the shop's details.
            ['design', 'Choose your theme', $first && ($t = self::theme($shop)) ? 'You chose “'.$t['name'].'”. You can change it at any time.' : 'Pick how your website looks. You can keep the standard design, and change it later.', !$first || $hasDomain,
                [$link($first ? 'Change theme' : 'Browse themes', 'ra.website.themes', RaStorefrontThemes::enabled())], $first && self::theme($shop) !== null],
            ['details', 'Shop details and logo', 'Your logo, favicon, social links and the reviews banner customers see first.', false,
                [$link('Open site settings', 'ra.website.settings.site')]],
            ['branches', 'Branches and opening hours', 'Each branch address, opening hours, map and booking slots.', false,
                [$link('Open branches', 'ra.website.settings.branches')]],
            ['domain', 'Your website address', 'The domain name customers type, and which branch it opens on.', false,
                [$link('Open website domains', 'ra.website.domains')], $hasDomain],
            ['repairs', 'Repairs and prices', 'Which repairs each branch offers online, and their prices.', false,
                [$link('Open branch repair settings', 'ra.website.branch_repairs')]],
            ['payments', 'How customers pay', 'The payment methods customers can use for Buy and Repair.', false,
                [$link('Open payments', 'ra.website.settings.payments')]],
            ['delivery', 'Collection and delivery', 'Collection, Royal Mail, who pays delivery, and service charges.', true,
                [$link('Open collection and UK delivery', 'ra.website.fulfilment'), $link('Services & charges', 'ra.website.settings.services')]],
            ['homepage', 'Homepage', 'The products and slides on your homepage.', true,
                [$link('Buy homepage', 'ra.website.home-sections'), $link('Homepage and repair options', 'ra.website.home-content',
                    RaWebsiteHome::installed() && (RaWebsiteHome::homeEnabled() || RaWebsiteHome::repairModesEnabled()))]],
            ['emails', 'Customer emails', 'The confirmation emails customers receive.', true,
                [$link('Open customer emails', 'ra.website.customer-emails')]],
            ['chat', 'Website chat', 'Let customers message you from your website.'.(RaAppWeb::noEva() ? '' : ' You can let Eva answer prices and opening hours.'), true,
                [RaLiveChat::enabled() && ($l = $link('Open website chat', 'ra.website.settings.site')) ? ['url' => $l['url'].'#live-chat'] + $l : null]],
            ['extras', 'Extras', 'Optional: newsletter sign-ups, offers and giveaways, repair booking offers and a booking widget for another website.', true,
                [$link('Newsletter subscribers', 'ra.newsletter.index'), $link('Offers & Giveaways', 'ra.giveaways', RaGiveaways::available()),
                 $link('Repair booking offers', 'ra.website.repair-offers'),
                 $link('Website booking widget', 'ra.website-widget', \App\Services\Website\RaWebsiteWidget::available())]],
        ];
        if ($live = self::goLiveStep($shop)) $defs[] = $live;
        $saved = DB::table('ra_website_setup_steps')->where('ra_shop_id', $shop)->pluck('status', 'step');
        $out = [];
        foreach ($defs as $d) {
            $links = array_values(array_filter($d[4]));
            if (!$links) continue;   // nothing to open (for example themes switched off): the step is left out
            $status = $saved[$d[0]] ?? (($d[5] ?? false) ? 'done' : null);
            $out[] = ['key' => $d[0], 'title' => $d[1], 'text' => $d[2], 'optional' => $d[3], 'links' => $links, 'status' => $status,
                'auto' => ($d[5] ?? false) && !isset($saved[$d[0]]), 'manual' => $d[6] ?? true];
        }
        return $out;
    }

    public static function set(int $shop, int $actor, string $step, string $action): void
    {
        $steps = collect(self::steps($shop))->keyBy('key');
        abort_unless($steps->has($step) && in_array($action, ['done', 'skip', 'reopen'], true), 404);
        abort_unless($steps[$step]['manual'], 422, 'This step finishes by itself when your theme is live.');
        if ($action === 'skip' && !$steps[$step]['optional']) abort(422, 'This step is needed for your website.');
        $before = DB::table('ra_website_setup_steps')->where('ra_shop_id', $shop)->where('step', $step)->value('status');
        if ($action === 'reopen') {
            DB::table('ra_website_setup_steps')->where('ra_shop_id', $shop)->where('step', $step)->delete();
        } else {
            DB::table('ra_website_setup_steps')->updateOrInsert(['ra_shop_id' => $shop, 'step' => $step],
                ['status' => $action === 'skip' ? 'skipped' : 'done', 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        }
        if (Schema::hasTable('ra_audit_logs')) {
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => 'website.setup_step',
                'details' => json_encode(['step' => $step, 'before' => $before, 'action' => $action]), 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
