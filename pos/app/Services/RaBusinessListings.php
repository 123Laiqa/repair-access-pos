<?php

namespace App\Services;

use Illuminate\Support\Facades\{DB, Schema};

/**
 * Business Listings (item 9 of the 17 Dec brief): where a repair shop should be listed, and how far each one has got.
 * Repair Access never signs up or posts for the shop. The owner opens each directory and records the result here.
 */
final class RaBusinessListings
{
    /** Directory home pages. The shop opens them itself; nothing is sent from the POS. */
    public const DIRECTORIES = [
        'google' => ['name' => 'Google Business Profile', 'url' => 'https://www.google.com/business/', 'why' => 'Shows your shop on Google Maps and in local search.'],
        'apple' => ['name' => 'Apple Business Connect', 'url' => 'https://businessconnect.apple.com/', 'why' => 'Shows your shop in Apple Maps on iPhones.'],
        'bing' => ['name' => 'Bing Places', 'url' => 'https://www.bingplaces.com/', 'why' => 'Shows your shop in Bing and Microsoft maps.'],
        'trustpilot' => ['name' => 'Trustpilot', 'url' => 'https://business.trustpilot.com/', 'why' => 'Collects public reviews from your customers.'],
        'threebestrated' => ['name' => 'ThreeBestRated', 'url' => 'https://threebestrated.co.uk/', 'why' => 'Lists highly rated local businesses by town.'],
        'yell' => ['name' => 'Yell', 'url' => 'https://www.yell.com/', 'why' => 'A UK business directory many customers still search.'],
        'local' => ['name' => 'Local directories', 'url' => null, 'why' => 'Your council, high street or chamber of commerce directory.'],
    ];

    public const STATUSES = ['todo' => 'Not started', 'submitted' => 'Submitted', 'live' => 'Live', 'skipped' => 'Not for us'];

    public static function available(): bool
    {
        return RaMarketing::enabled() && (bool) config('ra_marketing.listings.enabled') && Schema::hasTable('ra_business_listings');
    }

    /** The shop's town from its main or first active branch, or null so pages can say "your area". */
    public static function town(int $shop): ?string
    {
        $main = Schema::hasColumn('ra_shops', 'main_branch_id') ? DB::table('ra_shops')->where('id', $shop)->value('main_branch_id') : null;
        if (! Schema::hasColumn('ra_branches', 'city')) return null;
        $b = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)
            ->when($main, fn ($q) => $q->orderByRaw('id = ? desc', [$main]))->orderBy('id')->value('city');
        $b = trim((string) $b);

        return $b !== '' ? $b : null;
    }

    public static function rows(int $shop): array
    {
        $saved = DB::table('ra_business_listings')->where('ra_shop_id', $shop)->get()->keyBy('directory');
        $out = [];
        foreach (self::DIRECTORIES as $key => $d) {
            $s = $saved->get($key);
            $out[$key] = $d + ['status' => $s->status ?? 'todo', 'listing_url' => $s->listing_url ?? null];
        }

        return $out;
    }

    public static function save(int $shop, int $user, string $directory, string $status, ?string $url): void
    {
        abort_unless(isset(self::DIRECTORIES[$directory]) && isset(self::STATUSES[$status]), 422);
        DB::table('ra_business_listings')->updateOrInsert(['ra_shop_id' => $shop, 'directory' => $directory],
            ['status' => $status, 'listing_url' => $url ?: null, 'updated_by' => $user, 'updated_at' => now(), 'created_at' => now()]);
    }
}
