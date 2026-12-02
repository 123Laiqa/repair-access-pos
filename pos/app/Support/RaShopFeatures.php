<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class RaShopFeatures
{
    public const DEFAULT_PLAN = 1;
    public const DEFINITIONS = [
        'royal-mail' => [
            'name' => 'Royal Mail Click & Drop',
            'description' => 'Connect your shipping account to see its postal services. Switching this off pauses access and keeps your connection.',
        ],
        'repair-packaging' => [
            'name' => 'Postal repair packaging',
            'description' => 'Record customer requests for a box or envelope and confirm when the branch posts it. Switching off pauses packaging work and keeps its history.',
        ],
        'website-order-alerts' => [
            'name' => 'Website order alerts',
            'description' => 'Show staff their unread collection orders from Buy and Accessories. Each staff member can turn on sound for their browser. Pausing alerts keeps orders and read history.',
        ],
        'website-customer-receipts' => [
            'name' => 'Website customer confirmations',
            'description' => 'Email customers after a collection order, trade-in request or repair booking. Switching off keeps the website open and preserves your email settings.',
        ],
        'website-merchandising' => [
            'name' => 'Buy homepage selections',
            'description' => 'Choose which Buy products appear in the two homepage collections. Turning this off restores automatic collections and keeps your saved selections.',
        ],
        'shared-catalogue' => [
            'name' => 'Shared device catalogue',
            'description' => 'Let staff browse published models and let owners and managers add them to the shop. Existing shop models and photos stay available in the device library.',
        ],
        'retail-customer-app' => [
            'name' => 'Retail customer app (5G Connect pilot)',
            'description' => 'Give customers app access to this pilot shop’s catalogue, pay-at-store orders, trade-ins, repair bookings and account history. Switching off preserves customer records and website access.',
        ],
        'catalogue-api' => [
            'name' => 'Catalogue API access',
            'description' => 'Allow a connected website or app to read this shop’s catalogue with its approved catalogue key. Turning this off pauses new reads by those clients. API keys and existing records are kept.',
        ],
    ];

    public static function states(int $shop): array
    {
        $plan = DB::table('ra_feature_shop_plans')->where('ra_shop_id', $shop)->value('plan_id') ?? self::DEFAULT_PLAN;
        $included = DB::table('ra_feature_entitlements')->where('plan_id', $plan)->pluck('feature')->flip();
        $preferences = DB::table('ra_feature_preferences')->where('ra_shop_id', $shop)->pluck('enabled', 'feature');
        $states = [];
        foreach (self::DEFINITIONS as $key => $info) {
            $entitled = $included->has($key);
            $preference = (bool) $preferences->get($key, true);
            $states[$key] = $info + ['entitled' => $entitled, 'preferred' => $preference, 'enabled' => $entitled && $preference];
        }
        return $states;
    }

    public static function allows(int $shop, string $feature): bool
    {
        return self::states($shop)[$feature]['enabled'] ?? false;
    }
}
