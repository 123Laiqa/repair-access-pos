<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * SEO A1: crawlable pages generated from the shop's live, published catalogue.
 * Everything comes from POS data (no invented content). A shop starts switched off.
 */
final class RaSeo
{
    public const DEFAULTS = [
        'repair_title' => '{model} Repair in {area} – from £{price} | {shop}',
        'repair_description' => '{model} repairs at {shop}, {area}: {services}. Prices from £{price}. Request a repair online or visit us.',
        'product_title' => '{name} – £{price} | {shop}, {area}',
        'product_description' => 'Buy {name} from {shop} in {area} for £{price}. In stock now. Collect and pay in store.',
    ];
    public const TITLE_MAX = 65;
    public const DESCRIPTION_MAX = 160;

    public static function installed(): bool
    {
        return Schema::hasTable('ra_seo_settings');
    }

    public static function settings(int $shopId): object
    {
        $row = self::installed() ? DB::table('ra_seo_settings')->where('ra_shop_id', $shopId)->first() : null;
        $s = (object) array_merge(['enabled' => false, 'area' => null, 'include_repairs' => true, 'include_products' => true,
            'include_branches' => true, 'booking_path' => null], self::DEFAULTS, array_filter((array) $row, fn ($v) => $v !== null));
        foreach (['enabled', 'include_repairs', 'include_products', 'include_branches'] as $k) $s->$k = (bool) $s->$k;
        return $s;
    }

    public static function enabled(int $shopId): bool
    {
        return self::settings($shopId)->enabled;
    }

    public static function slug(string $text): string
    {
        return Str::slug($text) ?: 'item';
    }

    /** Area used in titles: the shop's setting, else the main branch's town. */
    public static function area(int $shopId, array $site): string
    {
        $s = self::settings($shopId);
        return trim((string) ($s->area ?: ($site['main_branch']['city'] ?? '')));
    }

    /** " in Burnley", or nothing when the shop has no town set yet. */
    public static function in(string $area): string
    {
        return $area === '' ? '' : ' in '.$area;
    }

    /** The first candidate that fits, else the first one cut to length. */
    public static function fit(array $candidates, int $max): string
    {
        foreach ($candidates as $c) if (mb_strlen($c) <= $max) return $c;
        return self::cut($candidates[0], $max);
    }

    /**
     * Every public page for the shop, keyed by path. Built from StorefrontCatalogue (tenant must already be set),
     * so unpublished, zero-stock and cost data never appear.
     */
    public static function pages(int $shopId, array $site, array $items): array
    {
        $s = self::settings($shopId);
        $area = self::area($shopId, $site);
        $vars = ['shop' => $site['name'], 'area' => $area];
        $pages = [];
        // 18 Dec (RA_SEO_SERVICE_PAGES_ENABLED): photos, Book/Buy links into the website and one page per repair service.
        $plus = (bool) config('ra_seo_pages.enabled');
        $photos = $plus ? RaCataloguePhotos::forShop($shopId) : [];
        if ($s->include_repairs) {
            $seen = [];
            foreach ($items as $i) {
                if (($i['channel'] ?? null) !== 'repair' || empty($i['services'])) continue;
                $brand = self::slug((string) ($i['brand'] ?? 'other'));
                $model = self::slug((string) $i['name']);
                $id = (int) substr((string) $i['id'], 7);
                $path = "repairs/$brand/$model";
                if (isset($seen[$path])) $path .= '-'.$id;
                $seen[$path] = true;
                $price = min(array_map(fn ($sv) => (float) $sv[1], $i['services']));
                $names = array_map(fn ($sv) => (string) $sv[0], $i['services']);
                $v = $vars + ['model' => (string) $i['name'], 'brand' => (string) ($i['brand'] ?? ''), 'price' => self::money($price),
                    'services' => self::list($names, 4)];
                $pages[$path] = ['key' => 'repair-'.$id, 'type' => 'repair', 'path' => $path, 'item' => $i,
                    'title' => self::fill($s->repair_title, $v), 'description' => self::fill($s->repair_description, $v),
                    'h1' => $i['name'].' repair'.self::in($area), 'brand' => (string) ($i['brand'] ?? ''), 'brand_slug' => $brand];
                if (!$plus) continue;
                $book = $s->booking_path ?: '/#/repair/product/repair-'.$id;
                $pages[$path] += ['photos' => $photos['model'][$id] ?? [], 'book_url' => $book, 'model_path' => $path];
                $seenService = [];
                foreach ($i['services'] as $sv) {
                    $svSlug = self::slug((string) $sv[0]);
                    if (isset($seenService[$svSlug])) continue;
                    $seenService[$svSlug] = true;
                    $svPrice = self::money((float) $sv[1]);
                    $multi = count(array_unique(array_values((array) ($i['branchRepairPrices']->{$sv[0]} ?? [])))) > 1;
                    $from = $multi ? 'from ' : '';
                    $sp = $path.'/'.$svSlug;
                    $pages[$sp] = ['key' => 'service-'.$id.'-'.$svSlug, 'type' => 'service', 'path' => $sp, 'item' => $i, 'service' => (string) $sv[0],
                        'price' => (float) $sv[1], 'from' => $multi,
                        'title' => self::fit([$i['name'].' '.$sv[0].self::in($area).' – '.$from.'£'.$svPrice.' | '.$site['name'],
                            $i['name'].' '.$sv[0].self::in($area).' – '.$from.'£'.$svPrice, $i['name'].' '.$sv[0].' – £'.$svPrice], self::TITLE_MAX),
                        'description' => self::cut($sv[0].' for '.($i['brand'] ? $i['brand'].' ' : '').$i['name'].' at '.$site['name'].self::in($area).', '.$from.'£'.$svPrice
                            .'. Book online, then bring your device in or arrange collection.', self::DESCRIPTION_MAX),
                        'h1' => $i['name'].' '.$sv[0].self::in($area), 'brand' => (string) ($i['brand'] ?? ''), 'brand_slug' => $brand,
                        'model_path' => $path, 'photos' => $photos['model'][$id] ?? [], 'book_url' => $book];
                }
            }
        }
        if ($s->include_products) {
            foreach ($items as $i) {
                if (!in_array($i['channel'] ?? null, ['buy', 'accessories'], true) || ($i['stock'] ?? 0) <= 0 || ($i['price'] ?? 0) <= 0) continue;
                $id = (int) substr((string) $i['id'], 6);
                $path = 'shop/'.self::slug((string) $i['name']).'-'.$id;
                $v = $vars + ['name' => (string) $i['name'], 'price' => self::money((float) $i['price'])];
                $pages[$path] = ['key' => 'product-'.$id, 'type' => 'product', 'path' => $path, 'item' => $i,
                    'title' => self::fill($s->product_title, $v), 'description' => self::fill($s->product_description, $v), 'h1' => (string) $i['name']];
                if ($plus) $pages[$path] += ['photos' => $photos['product'][$id] ?? [], 'buy_url' => '/#/'.$i['channel'].'/product/stock-'.$id];
            }
        }
        if ($s->include_branches) {
            foreach ($site['branches'] as $b) {
                $path = 'branches/'.self::slug((string) $b['name']);
                $town = $b['city'] ?: $area;
                $pages[$path] = ['key' => 'branch-'.$b['id'], 'type' => 'branch', 'path' => $path, 'branch' => $b,
                    'title' => self::fit([$b['name'].' Phone Repairs'.self::in($town).' | '.$site['name'], $b['name'].' Phone Repairs'.self::in($town),
                        $b['name'].' | '.$site['name']], self::TITLE_MAX),
                    'description' => self::cut('Visit '.$site['name'].' '.$b['name'].($b['address_line1'] ? ', '.$b['address_line1'] : '').($town !== '' ? ', '.$town : '')
                        .'. Phone, tablet and laptop repairs, devices and accessories. Opening hours, directions and contact details.', self::DESCRIPTION_MAX),
                    'h1' => $site['name'].' – '.$b['name']];
            }
        }
        $overrides = self::installed() ? DB::table('ra_seo_overrides')->where('ra_shop_id', $shopId)->get()->keyBy('page_key') : collect();
        foreach ($pages as &$p) {
            $p['area'] = $area;
            $o = $overrides->get($p['key']);
            if ($o?->title) $p['title'] = $o->title;
            if ($o?->description) $p['description'] = $o->description;
            $p['overridden'] = (bool) $o;
        }
        return $pages;
    }

    /** Problems a shop admin can fix: long or duplicate titles, thin pages, missing branch details. */
    public static function issues(array $pages, array $site): array
    {
        $out = [];
        $titles = [];
        foreach ($pages as $p) {
            if (mb_strlen($p['title']) > self::TITLE_MAX) $out[] = ['page' => $p['path'], 'issue' => 'Title is longer than '.self::TITLE_MAX.' characters, so Google may cut it off.'];
            if (mb_strlen($p['description']) > self::DESCRIPTION_MAX) $out[] = ['page' => $p['path'], 'issue' => 'Description is longer than '.self::DESCRIPTION_MAX.' characters.'];
            $titles[mb_strtolower($p['title'])][] = $p['path'];
            if ($p['type'] === 'branch') {
                $b = $p['branch'];
                if (!$b['address_line1'] || !$b['postcode']) $out[] = ['page' => $p['path'], 'issue' => 'Branch address or postcode is missing.'];
                if (!$b['hours'] && !$b['hours_text']) $out[] = ['page' => $p['path'], 'issue' => 'Opening hours are missing.'];
                if (!$b['landline'] && !$b['mobile']) $out[] = ['page' => $p['path'], 'issue' => 'No phone number for this branch.'];
            }
        }
        $first = reset($pages);
        if ($first && ($first['area'] ?? '') === '') $out[] = ['page' => 'All pages', 'issue' => 'No town or area is set, so titles cannot say where you are. Add a town in the settings above or a city on your main branch.'];
        foreach ($titles as $paths) if (count($paths) > 1) $out[] = ['page' => implode(', ', array_slice($paths, 0, 3)), 'issue' => 'Pages share the same title. Give each page its own title.'];
        return $out;
    }

    public static function sitemap(string $base, array $pages): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (array_merge([''], array_keys($pages)) as $path) {
            $x .= '  <url><loc>'.htmlspecialchars($base.'/'.$path, ENT_XML1).'</loc></url>'."\n";
        }
        return $x.'</urlset>'."\n";
    }

    public static function robots(string $base, bool $seoOn, bool $preview): string
    {
        if ($preview) return "User-agent: *\nDisallow: /\n";
        $txt = "User-agent: *\nDisallow: /storefront/account/\nDisallow: /shop-request.php\nDisallow: /shop-paid.php\nAllow: /\n";
        return $seoOn ? $txt."Sitemap: $base/sitemap.xml\n" : $txt;
    }

    /** schema.org JSON-LD for a page. Only real POS data; nothing is added that the shop did not publish. */
    public static function jsonLd(array $page, array $site, string $base): array
    {
        $graph = [];
        $business = fn (array $b) => array_filter([
            '@type' => 'MobilePhoneStore', 'name' => $site['name'].($b['is_main'] ?? false ? '' : ' – '.$b['name']),
            'url' => $base.'/branches/'.self::slug((string) $b['name']), 'telephone' => $b['landline'] ?: $b['mobile'],
            'image' => $b['image'] ?? $site['logo'],
            'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => trim(($b['address_line1'] ?? '').' '.($b['address_line2'] ?? '')) ?: null,
                'addressLocality' => $b['city'] ?? null, 'postalCode' => $b['postcode'] ?? null, 'addressCountry' => 'GB']),
            'geo' => ($b['latitude'] ?? null) !== null ? ['@type' => 'GeoCoordinates', 'latitude' => $b['latitude'], 'longitude' => $b['longitude']] : null,
            'openingHoursSpecification' => array_values(array_map(fn ($h) => ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $h['day'],
                'opens' => substr((string) $h['opens'], 0, 5), 'closes' => substr((string) $h['closes'], 0, 5)],
                array_filter($b['hours'] ?? [], fn ($h) => !$h['closed'] && $h['opens'] && $h['closes']))) ?: null,
            'sameAs' => array_values(array_filter([...array_values((array) ($site['socials'] ?? [])), $b['map_profile_url'] ?? null])) ?: null,
        ], fn ($v) => $v !== null && $v !== []);
        $crumbs = [['Home', $base.'/']];
        if ($page['type'] === 'branch') {
            $graph[] = $business($page['branch']);
            $crumbs[] = [$page['branch']['name'], $base.'/'.$page['path']];
        } elseif ($page['type'] === 'repair') {
            $i = $page['item'];
            $graph[] = ['@type' => 'Service', 'name' => $i['name'].' repair', 'serviceType' => 'Phone repair',
                ...(!empty($page['photos']) ? ['image' => array_column($page['photos'], 'url')] : []),
                'provider' => ['@type' => 'MobilePhoneStore', 'name' => $site['name'], 'url' => $base.'/'],
                'areaServed' => ($page['area'] ?? '') ?: null,
                'hasOfferCatalog' => ['@type' => 'OfferCatalog', 'name' => $i['name'].' repairs', 'itemListElement' => array_map(fn ($sv) => [
                    '@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => $sv[0]], 'price' => number_format((float) $sv[1], 2, '.', ''), 'priceCurrency' => 'GBP'], $i['services'])]];
            $crumbs[] = ['Repairs', $base.'/repairs'];
            $crumbs[] = [$page['brand'], $base.'/repairs/'.$page['brand_slug']];
            $crumbs[] = [$i['name'], $base.'/'.$page['path']];
        } elseif ($page['type'] === 'service') {
            $i = $page['item'];
            $graph[] = array_filter(['@type' => 'Service', 'name' => $i['name'].' '.$page['service'], 'serviceType' => $page['service'],
                'provider' => ['@type' => 'MobilePhoneStore', 'name' => $site['name'], 'url' => $base.'/'],
                'areaServed' => ($page['area'] ?? '') ?: null, 'url' => $base.'/'.$page['path'],
                'image' => array_column($page['photos'] ?? [], 'url') ?: null,
                'offers' => ['@type' => 'Offer', 'price' => number_format($page['price'], 2, '.', ''), 'priceCurrency' => 'GBP', 'url' => $base.'/'.$page['path']]]);
            $crumbs[] = ['Repairs', $base.'/repairs'];
            $crumbs[] = [$page['brand'], $base.'/repairs/'.$page['brand_slug']];
            $crumbs[] = [$i['name'], $base.'/'.$page['model_path']];
            $crumbs[] = [$page['service'], $base.'/'.$page['path']];
        } elseif ($page['type'] === 'product') {
            $i = $page['item'];
            $graph[] = array_filter(['@type' => 'Product', 'name' => $i['name'], 'brand' => !empty($i['brand']) ? ['@type' => 'Brand', 'name' => $i['brand']] : null,
                'image' => array_column($page['photos'] ?? [], 'url') ?: null,
                'itemCondition' => self::condition($i['grade'] ?? null),
                'offers' => ['@type' => 'Offer', 'price' => number_format((float) $i['price'], 2, '.', ''), 'priceCurrency' => 'GBP',
                    'availability' => 'https://schema.org/InStock', 'url' => $base.'/'.$page['path'],
                    'availableDeliveryMethod' => 'https://schema.org/OnSitePickup', 'seller' => ['@type' => 'Organization', 'name' => $site['name']]]]);
            $crumbs[] = ['Shop', $base.'/'];
            $crumbs[] = [$i['name'], $base.'/'.$page['path']];
        }
        $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn ($c, $n) => ['@type' => 'ListItem', 'position' => $n + 1, 'name' => $c[0], 'item' => $c[1]], $crumbs, array_keys($crumbs))];
        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    private static function condition(?string $grade): ?string
    {
        if ($grade === null || $grade === '') return null;
        return str_contains(strtolower($grade), 'new') && !str_contains(strtolower($grade), 'like') ? 'https://schema.org/NewCondition' : 'https://schema.org/RefurbishedCondition';
    }

    public static function fill(string $template, array $vars): string
    {
        if (trim((string) ($vars['area'] ?? '')) === '') $template = preg_replace('/(\s+in|,)\s*\{area\}/', '', $template);
        $out = preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($vars[$m[1]] ?? ''), $template);
        return trim(preg_replace('/\s+/', ' ', (string) $out));
    }

    public static function money(float $pounds): string
    {
        return fmod($pounds, 1.0) === 0.0 ? number_format($pounds, 0) : number_format($pounds, 2);
    }

    private static function list(array $names, int $max): string
    {
        $names = array_values(array_unique($names));
        $shown = array_slice($names, 0, $max);
        return implode(', ', $shown).(count($names) > $max ? ' and more' : '');
    }

    private static function cut(string $s, int $max): string
    {
        return mb_strlen($s) <= $max ? $s : rtrim(mb_substr($s, 0, $max - 1)).'…';
    }
}
