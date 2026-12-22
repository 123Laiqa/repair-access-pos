<?php

namespace App\Support;

use App\Services\Platform\RaWebhooks;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Every integration on the agreed list with its real state, so the POS only promises what works today.
 *  ready: works now for this shop;  off: built but switched off (needs the provider account and approval);
 *  soon: not built yet;  hold: on hold by decision (marketplaces).
 */
final class RaIntegrationsDirectory
{
    public const LABELS = ['ready' => 'Ready', 'off' => 'Built, switched off', 'soon' => 'Coming soon', 'hold' => 'On hold'];

    public static function groups(int $shop): array
    {
        $on = fn (string $key) => (bool) config($key);
        $feature = fn (string $f) => RaShopFeatures::allows($shop, $f);
        $state = fn (bool $built, bool $ready) => $ready ? 'ready' : ($built ? 'off' : 'soon');
        $sms = $on('ra_customer_comms.sms_enabled') && config('ra_customer_comms.sms_provider') === 'twilio';
        $g = [
            'Accounting' => [
                ['QuickBooks', $state(true, $on('ra_quickbooks.enabled')), 'Daily sales summaries to QuickBooks Online.', 'ra.accounting.index'],
                ['Xero', $state(true, $on('ra_xero.enabled')), 'Daily sales summaries to Xero.', 'ra.accounting.index'],
                ['Sage', $state(true, $on('ra_sage.enabled')), 'Daily sales summaries to Sage Business Cloud.', 'ra.accounting.index'],
            ],
            'Card readers and payments' => [
                ['SumUp', 'ready', 'Solo card readers at the till.', 'ra.terminals'],
                ['Worldpay', 'ready', 'IPS Cloud card terminals at the till.', 'ra.terminals'],
                ['Stripe Terminal', $state(true, $on('ra_stripe_terminal.enabled')), 'Stripe smart readers, paid into your own Stripe account.', 'ra.terminals'],
                ['Dojo', $state(true, $on('ra_dojo.enabled')), 'Dojo (Paymentsense) Pay at Counter terminals.', 'ra.terminals'],
                ['Square Terminal', $state(true, $on('ra_square.terminal_enabled')), 'Square Terminal at the till, paid into your own Square account.', 'ra.terminals'],
                ['PayPal', $state(true, $on('ra_paypal.enabled')), 'Customers can pay repair payment links with PayPal.', $on('ra_paypal.enabled') ? 'ra.paypal' : null],
                ['Klarna', $state(true, $on('ra_pay_later.klarna.enabled')), 'Pay later on repair payment links.', $on('ra_pay_later.klarna.enabled') ? ['ra.pay-later', 'klarna'] : null],
                ['Clearpay', $state(true, $on('ra_pay_later.clearpay.enabled')), 'Pay in 4 on repair payment links.', $on('ra_pay_later.clearpay.enabled') ? ['ra.pay-later', 'clearpay'] : null],
            ],
            'Messages and phone' => [
                ['Twilio SMS', $state(true, $sms), 'Repair updates and links by text message.', null],
                ['WhatsApp Business', $state(true, $on('ra_whatsapp.enabled')), 'Repair updates on WhatsApp.', null],
                ['RingCentral', 'soon', 'Calls and caller look-up.', null],
                ['Aircall', $state(true, $on('ra_aircall.enabled')), 'Caller look-up: customer and open repairs on incoming calls.', $on('ra_aircall.enabled') ? 'ra.aircall' : null],
                ['Microsoft Teams Phone', 'soon', 'Calls and caller look-up.', null],
            ],
            'Shipping' => [
                ['Royal Mail Click & Drop', $state(true, $feature('royal-mail')), 'Postage labels for online orders.', 'ra.royal-mail.settings'],
                ['DPD', 'soon', 'Courier labels.', null],
                ['Parcel2Go', $state(true, $on('ra_parcel2go.enabled')), 'Courier price comparison.', $on('ra_parcel2go.enabled') ? 'ra.parcel2go' : null],
                ['ShipStation', $state(true, $on('ra_shipstation.enabled')), 'Tracking numbers from ShipStation onto your web orders.', $on('ra_shipstation.enabled') ? 'ra.shipstation' : null],
            ],
            'Device checks' => [
                ['PhoneCheck', $state(true, $feature('repair-diagnostics') && Schema::hasTable('ra_diagnostic_imports')),
                    'Import a PhoneCheck CSV export into the repair (one device per file). A live connection needs PhoneCheck API access.', null],
                ['CheckMEND and IMEI checks', $state(true, $on('ra_connections.imei_checks_enabled')), 'Blacklist and finance checks before you buy a device.', 'ra.device-checks'],
            ],
            'Parts suppliers' => [
                ['Mobile Sentrix', 'soon', 'Order parts from inside the POS.', null],
                ['Injured Gadgets', 'soon', 'Order parts from inside the POS.', null],
            ],
            'Marketing and reviews' => [
                ['Google reviews', $state(true, $on('ra_aftercare.reviews_enabled')), 'Ask customers for a Google review after collection.', null],
                ['Mailchimp', $state(true, $on('ra_mailchimp.enabled')), 'Newsletter subscribers to your Mailchimp audience, unsubscribes both ways.', $on('ra_mailchimp.enabled') ? 'ra.mailchimp' : null],
                ['Klaviyo', $state(true, $on('ra_klaviyo.enabled')), 'Newsletter subscribers to your Klaviyo list, unsubscribes both ways.', $on('ra_klaviyo.enabled') ? 'ra.klaviyo' : null],
                ['Trustpilot', $state(true, (bool) config('ra_aftercare.trustpilot_enabled') && $on('ra_aftercare.reviews_enabled')), 'Trustpilot invitations with your review requests.', 'ra.aftercare.reviews'],
                ['Meta and TikTok research', $state(true, \App\Services\RaResearch::available()), 'Competitors\' ads and Instagram posts, through your own Meta and TikTok accounts. Nothing is scraped.', 'ra.research'],
            ],
            'Sales channels' => [
                ['WooCommerce', $state(true, $on('ra_connections.woocommerce_enabled')), 'Stock and orders with a WooCommerce shop.', 'ra.woocommerce'],
                ['Shopify', $on('ra_marketplaces.shopify.enabled') ? 'ready' : 'hold', 'Stock, prices and orders with your own Shopify store (your custom-app access token).', $on('ra_marketplaces.shopify.enabled') ? ['ra.marketplaces.show', 'shopify'] : null],
                ['eBay', 'hold', 'On hold.', null],
                ['Back Market', 'hold', 'On hold.', null],
            ],
            'Staff and calendars' => [
                ['Google Calendar', $state(true, $on('ra_google_calendar.enabled')), 'Repair bookings in your Google Calendar.', 'ra.google-calendar'],
                ['Outlook Calendar', $state(true, $on('ra_google_calendar.microsoft.enabled')), 'Repair bookings in your Microsoft 365 calendar.', $on('ra_google_calendar.microsoft.enabled') ? 'ra.google-calendar' : null],
                ['Deputy', 'soon', 'Staff rotas.', null],
                ['BrightHR', 'soon', 'Staff holidays and absence.', null],
            ],
            'Automation' => [
                ['Google Drive and Sheets', $state(true, \App\Services\RaGoogleDrive::available() && \App\Services\RaGoogleDrive::configured()), 'Prices, products, stock and reports in Google Sheets in your own Drive. Price edits update the POS after checks.', 'ra.google-drive'],
                ['Webhooks (Zapier, Make)', $state(true, RaWebhooks::available()), 'Send POS events to Zapier, Make or your own systems.', 'ra.integrations'],
                ['Public REST API', $state(true, (bool) config('ra_platform_tools.api_keys_enabled') && Schema::hasTable('ra_api_clients')), 'API keys for your own software.', 'ra.integrations'],
            ],
        ];
        if (\App\Services\RaGoogleConnect::on()) {
            $google = fn (string $s) => $state(true, \App\Services\RaGoogleConnect::ready($s));
            $g['Marketing and reviews'][] = ['Google Analytics and Search Console', $google('insights'), 'Website visitors and Google searches for your own website.', 'ra.google-connect'];
            $g['Marketing and reviews'][] = ['Google Business Profile', $google('business'), 'Your Google listing and posts for each branch.', 'ra.google-connect'];
            $g['Marketing and reviews'][] = ['Google Ads', $google('ads'), 'Clicks and spend from your own Google Ads account.', 'ra.google-connect'];
        }
        $owners = RaIntegrationOwners::overrides();
        foreach ($g as &$items) {
            $items = array_map(function ($i) use ($owners) {
                [$name, $params] = is_array($i[3]) ? [$i[3][0], array_slice($i[3], 1)] : [$i[3], []];
                // Shops only see what they can connect themselves: anything built but waiting on a platform account or
                // an owner switch shows as "Coming soon" (Taswar, 18 Dec). 'built' keeps the real state for admins.
                return ['name' => $i[0], 'state' => $i[1] === 'off' ? 'soon' : $i[1], 'built' => in_array($i[1], ['ready', 'off'], true), 'note' => $i[2],
                    'owner' => RaIntegrationOwners::owner($i[0], $owners),
                    'url' => $i[1] === 'ready' && $name && Route::has($name) && $name !== 'ra.integrations' ? route($name, $params) : null];
            }, $items);
        }
        return $g;
    }
}
