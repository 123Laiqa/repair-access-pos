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

    /** @return list<array{key:string,title:string,text:string,optional:bool,links:list<array{label:string,url:string}>,auto:bool}> */
    public static function steps(int $shop): array
    {
        $link = fn (string $label, string $route, bool $when = true) => $when && Route::has($route) ? ['label' => $label, 'url' => route($route)] : null;
        $hasDomain = Schema::hasTable('ra_storefront_domains') && DB::table('ra_storefront_domains')->where('ra_shop_id', $shop)->exists();
        $defs = [
            // First on the owner's word (22 Dec 2026): pick the look, then fill in the shop's details.
            ['design', 'Choose your theme', 'Pick how your website looks. You can keep the standard design, and change it later.', true,
                [$link('Browse themes', 'ra.website.themes', RaStorefrontThemes::enabled())]],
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
            ['extras', 'Extras', 'Optional: newsletter sign-ups, offers and giveaways, repair booking offers and a booking widget for another website.', true,
                [$link('Newsletter subscribers', 'ra.newsletter.index'), $link('Offers & Giveaways', 'ra.giveaways', RaGiveaways::available()),
                 $link('Repair booking offers', 'ra.website.repair-offers'),
                 $link('Website booking widget', 'ra.website-widget', \App\Services\Website\RaWebsiteWidget::available())]],
        ];
        $saved = DB::table('ra_website_setup_steps')->where('ra_shop_id', $shop)->pluck('status', 'step');
        $out = [];
        foreach ($defs as $d) {
            $links = array_values(array_filter($d[4]));
            if (!$links) continue;   // nothing to open (for example themes switched off): the step is left out
            $status = $saved[$d[0]] ?? (($d[5] ?? false) ? 'done' : null);
            $out[] = ['key' => $d[0], 'title' => $d[1], 'text' => $d[2], 'optional' => $d[3], 'links' => $links, 'status' => $status,
                'auto' => ($d[5] ?? false) && !isset($saved[$d[0]])];
        }
        return $out;
    }

    public static function set(int $shop, int $actor, string $step, string $action): void
    {
        $steps = collect(self::steps($shop))->keyBy('key');
        abort_unless($steps->has($step) && in_array($action, ['done', 'skip', 'reopen'], true), 404);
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
