<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who connects each integration (19 Dec call, rule decided by Claude at Taswar's request): if the account holds
 * the shop's own money, listings, customers or brand, the shop connects it; pure services run through Repair
 * Access's own accounts. Super Admin can move any integration between the two groups.
 */
final class RaIntegrationOwners
{
    public const SHOP = 'shop';
    public const PLATFORM = 'platform';

    /** Default: the shop connects these. Everything else runs through Repair Access. */
    public const SHOP_DEFAULT = [
        'Google Analytics and Search Console',
        'QuickBooks', 'Xero', 'Sage', 'SumUp', 'Worldpay', 'Stripe Terminal', 'Dojo', 'Square Terminal', 'PayPal', 'Klarna', 'Clearpay',
        'WooCommerce', 'Shopify', 'eBay', 'Back Market', 'Amazon', 'OnBuy', 'Google reviews', 'Meta and TikTok research', 'Mailchimp',
        'Klaviyo', 'Trustpilot', 'Google Calendar', 'Outlook Calendar', 'Google Drive and Sheets', 'Webhooks (Zapier, Make)', 'Public REST API',
        'Royal Mail Click & Drop', 'ShipStation', 'Parcel2Go', 'Mobile Sentrix', 'Injured Gadgets', 'Deputy', 'BrightHR', 'Aircall',
        'RingCentral', 'Microsoft Teams Phone', 'PhoneCheck', 'Google Ads', 'Facebook', 'Instagram', 'TikTok', 'Google Business Profile',
    ];

    public const LABELS = [self::SHOP => 'Shop connects', self::PLATFORM => 'Through Repair Access'];

    public static function overrides(): array
    {
        return Schema::hasTable('ra_integration_owners') ? DB::table('ra_integration_owners')->pluck('owner', 'name')->all() : [];
    }

    public static function owner(string $name, ?array $overrides = null): string
    {
        $overrides ??= self::overrides();
        return $overrides[$name] ?? (in_array($name, self::SHOP_DEFAULT, true) ? self::SHOP : self::PLATFORM);
    }

    public static function set(string $name, string $owner, int $actor): void
    {
        abort_unless(in_array($owner, [self::SHOP, self::PLATFORM], true), 422);
        $default = in_array($name, self::SHOP_DEFAULT, true) ? self::SHOP : self::PLATFORM;
        if ($owner === $default) DB::table('ra_integration_owners')->where('name', $name)->delete();
        else DB::table('ra_integration_owners')->updateOrInsert(['name' => $name], ['owner' => $owner, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'integration_owner.set',
            'details' => json_encode(['name' => $name, 'owner' => $owner]), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Every integration name in the directory plus the extra shop-side names, for the Super Admin table. */
    public static function names(): array
    {
        $names = [];
        foreach (RaIntegrationsDirectory::groups(0) as $group => $items) foreach ($items as $i) $names[$i['name']] = $group;
        foreach (['Amazon', 'OnBuy', 'Google Ads', 'Facebook', 'Instagram', 'TikTok', 'Google Business Profile'] as $n) $names[$n] ??= 'Shop accounts';
        foreach (RaPlatformResellNames::NAMES as $n) $names[$n] ??= 'Repair Access services';
        ksort($names);
        return $names;
    }
}
