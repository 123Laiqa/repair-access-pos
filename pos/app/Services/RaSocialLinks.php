<?php

namespace App\Services;

use App\Services\AgentPro\EvaVoice;
use App\Support\{RaDedicatedStorefront, RaStaffPortalOrigin, StorefrontTenant};
use Illuminate\Support\Facades\{DB, Schema};

/** The shop's own social pages, as plain links at the foot of its test website. A main website never gets them from here. */
final class RaSocialLinks
{
    public const SHOWN = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'twitter' => 'X', 'pinterest' => 'Pinterest', 'linkedin' => 'LinkedIn', 'snapchat' => 'Snapchat'];

    public static function on(int $shop): bool
    {
        $host = (string) StorefrontTenant::domain();
        $site = RaStaffPortalOrigin::site();
        return EvaVoice::named((string) config('ra_social_links.shops'), $shop) && RaCollectionRollout::isTestweb($host)
            && StorefrontTenant::bound() && StorefrontTenant::shop() === $shop && $site && $site->host === $host && (int) $site->ra_shop_id === $shop
            && $site->status === 'active' && request()->attributes->get(RaDedicatedStorefront::CUSTOMER) === true && self::ownAddress($shop, $site);
    }

    /** The pages belong to the shop. A second branch with a website of its own may be another business to its customers, so it shows none. */
    private static function ownAddress(int $shop, object $site): bool
    {
        $main = app(RaWebsiteSettings::class)->mainBranchId($shop);
        return !$site->default_branch_id || $main === null || (int) $site->default_branch_id === $main;
    }

    /** @return array<int, array{0:string,1:string}> name and address, confirmed links only */
    public static function for(int $shop): array
    {
        if (!Schema::hasColumn('ra_shop_social_links', 'checked_at')) return [];
        $saved = DB::table('ra_shop_social_links')->where('ra_shop_id', $shop)->where('visible', 1)->whereNotNull('checked_at')->pluck('url', 'channel');
        $out = [];
        foreach (self::SHOWN as $key => $name) if (str_starts_with((string) ($saved[$key] ?? ''), 'https://')) $out[] = [$name, $saved[$key]];
        return $out;
    }

    public static function page(string $html, int $shop, string $nonce): string
    {
        if (($at = strripos($html, '</body>')) === false || !self::on($shop) || !($links = self::for($shop))) return $html;
        $js = 'window.RA_SOCIAL='.json_encode($links, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).';'.file_get_contents(resource_path('views/ra/website/social-links.js'));
        return substr_replace($html, '<script nonce="'.$nonce.'">'.$js.'</script>', $at, 0);
    }
}
