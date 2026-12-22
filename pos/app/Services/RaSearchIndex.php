<?php

namespace App\Services;

use Illuminate\Support\Facades\Route;

/**
 * Owner, 19 Dec call: "Find a page" must find everything, including pages under Manage features and Settings that
 * are not in the menu. These search-only links are added to the menu search; they never show until something is typed.
 * Super Admin gets every Super Admin page; owners and managers get the settings pages.
 */
final class RaSearchIndex
{
    /** Super Admin labels and extra words; any other Super Admin page is named from its address. */
    private const ADMIN = [
        'ra.admin' => ['Super Admin home', 'dashboard shops create shop'],
        'ra.admin.platform-accounts' => ['Accounts and resell', 'google sign-in client id secret picker api keys drive sheets stripe accounts platform'],
        'ra.admin.google-drive' => ['Google Drive reports', 'google sheets drive reports'],
        'ra.admin.mailbox-settings' => ['Mailbox settings', 'email pos mailbox imap smtp'],
        'ra.admin.email-designs' => ['Email designs', 'templates customer emails'],
        'ra.admin.commercial' => ['Commercial settings', 'prices plans'],
        'ra.admin.privacy_locks' => ['Privacy locks', ''],
        'ra.admin.direct-debit' => ['Direct Debit', 'gocardless mandate'],
        'ra.admin.image-storage' => ['Image storage', 'imagekit photos'],
        'ra.admin.research' => ['Research', 'competitors meta'],
        'ra.admin.live_support' => ['Live support', 'chat'],
        'ra.admin.ai-staff' => ['Staff helper job status', 'ai vps deepseek token repair status'],
        'ra.admin.browser_assist' => ['Browser assist', 'chrome extension'],
        'ra.admin.moves' => ['Shops moving over', 'switch migration other pos'],
        'ra.admin.website_renewals' => ['Website renewals', 'domains'],
        'ra.admin.mfa_windows' => ['Authenticator setup window', 'two-step mfa 2fa'],
        'ra.admin.hosting' => ['Hosting setup', 'whm cpanel'],
        'ra.admin.enom' => ['Domains (eNom)', 'domain registrar'],
        'ra.admin.billing' => ['Billing', 'invoices subscriptions'],
        'ra.admin.pos-releases' => ['POS releases', 'update pos version'],
        'ra.admin.verifications' => ['Shop verifications', 'approve'],
        'ra.admin.sms' => ['SMS', 'text messages'],
        'ra.admin.wallet' => ['Wallet', 'credit'],
        'ra.admin.store' => ['Online platforms', 'marketplaces'],
        'ra.admin.theme-catalogue' => ['Theme catalogue', 'themes designs store'],
        'ra.admin.customer_app' => ['Customer app', 'mobile'],
        'ra.admin.company' => ['Company details', ''],
        'ra.admin.ai-agents' => ['AI agents', ''],
        'ra.features.admin' => ['Manage features (all shops)', 'switches modules'],
        'ra.w128.apis.index' => ['Website APIs', 'api keys'],
        'ra.master.manage' => ['Master catalogue & gallery', 'devices models brands'],
    ];

    /** Owner and manager settings pages that are often not in the menu. */
    private const SHOP = [
        'ra.features.shop' => ['Plugins', 'manage features settings switches modules turn on off connect apps'],
        'ra.email.index' => ['Mailbox', 'email inbox pos mailbox'],
        'ra.email.new-address' => ['Create email address', 'mailbox new address pos'],
        'ra.email.templates' => ['Email templates', 'mailbox templates'],
        'ra.email.signature' => ['Email signature', 'mailbox'],
        'ra.email.auto-replies' => ['Email auto-replies', 'mailbox'],
        'ra.price-lists.index' => ['Price lists', 'trade prices who can see prices website public'],
        'ra.trade-website.accounts' => ['Website trade accounts', 'trade buyers approve'],
        'ra.appearance.index' => ['Appearance', 'logo colours theme'],
        'ra.counter.settings' => ['Counter settings', 'till'],
        'ra.stripe.settings' => ['Stripe', 'card payments keys'],
        'ra.paypal' => ['PayPal', 'payments'],
        'ra.terminals' => ['Card terminals', 'card reader'],
        'ra.plan.index' => ['Plan and billing', 'subscription'],
        'ra.tax.settings' => ['Tax settings', 'vat'],
        'ra.tax.branch.index' => ['Branch tax settings', 'vat'],
        'ra.accounting.index' => ['Accounting', 'xero quickbooks sage'],
        'ra.royal-mail.settings' => ['Royal Mail', 'delivery shipping'],
        'ra.repair.settings' => ['Repair methods', 'booking'],
        'ra.sounds.shop' => ['Sounds', ''],
        'ra.privacy_lock' => ['Privacy lock', ''],
        'ra.website.hub' => ['Website management', 'site'],
        'ra.move' => ['Move from another POS', 'import switch transfer data repairdesk epos now shopify square'],
        'ra.website.domains' => ['Website domains', 'domain'],
        'ra.website.fulfilment' => ['Website delivery and collection', 'fulfilment dispatch'],
        'ra.notifications.settings' => ['Notification settings', 'alerts'],
        'ra.email-designs.index' => ['Customer email designs', 'emails'],
        'ra.catalog2.home' => ['Catalogue manager', 'devices brands models'],
        'ra.spt.website' => ['Website designs (SPT)', 'testweb designs sections'],
    ];

    /** @return list<array{label:string,url:string,words:string}> */
    public static function for($user): array
    {
        if (!$user) return [];
        $out = [];
        if ($user->ra_role === 'super_admin') {
            $names = array_keys(self::ADMIN);
            foreach (Route::getRoutes()->getRoutesByName() as $name => $r) {
                if (str_starts_with($name, 'ra.admin.') && in_array('GET', $r->methods(), true) && !str_contains($r->uri(), '{')
                    && !preg_match('/callback|connect|frame|token|download|export/', $name)) $names[] = $name;
            }
            foreach (array_unique($names) as $name) {
                if (!Route::has($name)) continue;
                [$label, $words] = self::ADMIN[$name] ?? [ucfirst(str_replace(['-', '_', '.'], ' ', substr($name, 9))), ''];
                $out[] = ['label' => $label, 'url' => route($name), 'words' => $words];
            }
            return $out;
        }
        if (!in_array($user->ra_role, ['owner', 'manager'], true)) return [];
        foreach (self::SHOP as $name => [$label, $words]) {
            if ($name === 'ra.spt.website' && !in_array((int) $user->ra_shop_id, array_map('intval', (array) config('ra_spt.shop_ids', [])), true)) continue;
            if ($name === 'ra.move' && !($user->ra_role === 'owner' && RaShopMove::enabled())) continue;
            if (Route::has($name)) $out[] = ['label' => $label, 'url' => route($name), 'words' => $words];
        }
        return $out;
    }
}
