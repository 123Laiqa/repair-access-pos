<?php

namespace App\Services;

/**
 * SEO A3: local listings (citations), backlinks and the Google services/products kit.
 * Name, address and phone (NAP) on every listing must match the branch exactly; this class says where they differ.
 */
final class RaSeoListings
{
    /** UK directories worth a listing for a local repair shop, most important first. */
    public const DIRECTORIES = [
        'Google Business Profile' => 'https://business.google.com/',
        'Apple Business Connect' => 'https://businessconnect.apple.com/',
        'Bing Places' => 'https://www.bingplaces.com/',
        'Facebook page' => 'https://www.facebook.com/pages/create',
        'Yell' => 'https://www.yell.com/free-listing/',
        'Thomson Local' => 'https://www.thomsonlocal.com/',
        'Yelp' => 'https://biz.yelp.co.uk/',
        'Trustpilot' => 'https://business.trustpilot.com/',
        'Nextdoor' => 'https://business.nextdoor.com/',
        'FreeIndex' => 'https://www.freeindex.co.uk/',
        'Scoot' => 'https://www.scoot.co.uk/',
        'Cylex' => 'https://www.cylex-uk.co.uk/',
        'Hotfrog' => 'https://www.hotfrog.co.uk/',
        'Foursquare' => 'https://foursquare.com/',
    ];

    /** Honest ways for a local shop to earn links. No paid links or link schemes. */
    public const BACKLINK_IDEAS = [
        'Local business association or chamber of commerce member page',
        'Sponsor a local sports club, school event or charity (sponsor page link)',
        'Local news story: new branch, charity repair day, e-waste recycling drive',
        'Suppliers and partners that list stockists or repair partners',
        'College or university student discount page',
        'Local blogs and community websites (guest guide: “how to make your phone battery last”)',
        'Landlord, letting agent or business park “local services” page',
        'Insurance or warranty companies that list approved repairers',
    ];

    public const STATUSES = ['todo' => 'To do', 'submitted' => 'Submitted', 'live' => 'Live', 'needs_fix' => 'Needs fixing', 'declined' => 'Declined'];

    /** The branch's own name, address and phone, as the website and Google show them. */
    public static function nap(string $shopName, object $branch): array
    {
        return [
            'name' => trim($shopName.' '.($branch->name ?? '')),
            'shop' => $shopName,
            'address' => trim((string) ($branch->address ?? '')),
            'postcode' => trim((string) ($branch->postcode ?? '')),
            'phone' => trim((string) (($branch->landline ?? '') ?: ($branch->mobile ?? ''))),
            'phones' => array_values(array_filter([(string) ($branch->landline ?? ''), (string) ($branch->mobile ?? '')])),
        ];
    }

    /** Differences between a listing and the branch. Empty listing fields are reported as missing, not wrong. */
    public static function compare(array $nap, object $listing): array
    {
        $out = [];
        if ($listing->listed_name !== null && $listing->listed_name !== '') {
            $n = self::name($listing->listed_name);
            if ($n !== self::name($nap['name']) && $n !== self::name($nap['shop'])) $out[] = 'Name differs: “'.$listing->listed_name.'”, expected “'.$nap['shop'].'”.';
        } else {
            $out[] = 'Name not recorded.';
        }
        if ($listing->listed_address !== null && $listing->listed_address !== '') {
            if (self::street($listing->listed_address) !== self::street($nap['address'])) $out[] = 'Address differs: “'.$listing->listed_address.'”, expected “'.$nap['address'].'”.';
        } else {
            $out[] = 'Address not recorded.';
        }
        if ($listing->listed_postcode !== null && $listing->listed_postcode !== '') {
            if (self::postcode($listing->listed_postcode) !== self::postcode($nap['postcode'])) $out[] = 'Postcode differs: '.$listing->listed_postcode.', expected '.$nap['postcode'].'.';
        } else {
            $out[] = 'Postcode not recorded.';
        }
        if ($listing->listed_phone !== null && $listing->listed_phone !== '') {
            if (!in_array(self::phone($listing->listed_phone), array_map([self::class, 'phone'], $nap['phones']), true)) $out[] = 'Phone differs: '.$listing->listed_phone.', expected '.$nap['phone'].'.';
        } else {
            $out[] = 'Phone not recorded.';
        }
        return $out;
    }

    public static function name(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('/\b(ltd|limited|llp|plc|co)\b\.?/u', '', $s);
        return preg_replace('/[^a-z0-9]+/u', '', str_replace('&', 'and', $s));
    }

    public static function street(string $s): string
    {
        $s = mb_strtolower(trim(explode(',', $s)[0]));
        $map = ['st' => 'street', 'rd' => 'road', 'ave' => 'avenue', 'ln' => 'lane', 'dr' => 'drive', 'sq' => 'square', 'pl' => 'place', 'ct' => 'court', 'cres' => 'crescent', 'tce' => 'terrace'];
        $words = preg_split('/[^a-z0-9]+/u', $s, -1, PREG_SPLIT_NO_EMPTY);
        return implode(' ', array_map(fn ($w) => $map[$w] ?? $w, $words));
    }

    public static function postcode(string $s): string
    {
        return strtoupper(preg_replace('/\s+/', '', $s));
    }

    public static function phone(string $s): string
    {
        $d = preg_replace('/\D+/', '', $s);
        if (str_starts_with($d, '44')) $d = '0'.substr($d, 2);
        return $d;
    }

    /**
     * Repair services grouped by name with a "from" price, ready to type into Google's services list
     * (service name up to 140 characters, description up to 300).
     */
    public static function services(array $items, string $shopName): array
    {
        $g = [];
        foreach ($items as $i) {
            if (($i['channel'] ?? null) !== 'repair') continue;
            foreach ($i['services'] ?? [] as $sv) {
                $name = trim((string) $sv[0]);
                $price = (float) $sv[1];
                if ($name === '' || $price <= 0) continue;
                $k = mb_strtolower($name);
                $g[$k] ??= ['name' => $name, 'from' => $price, 'models' => [], 'brands' => []];
                $g[$k]['from'] = min($g[$k]['from'], $price);
                $g[$k]['models'][(string) $i['name']] = true;
                if (!empty($i['brand'])) $g[$k]['brands'][(string) $i['brand']] = ($g[$k]['brands'][(string) $i['brand']] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($g as $s) {
            arsort($s['brands']);
            $n = count($s['models']);
            $brands = array_slice(array_keys($s['brands']), 0, 3);
            $desc = $s['name'].' for '.$n.' '.($n === 1 ? 'model' : 'models').($brands ? ', including '.implode(', ', $brands) : '').'. Prices from £'.RaSeo::money($s['from'])
                .' at '.$shopName.'. Exact price for your model on our website.';
            $out[] = ['name' => mb_substr($s['name'], 0, 140), 'from' => $s['from'], 'models' => $n, 'description' => mb_substr($desc, 0, 300)];
        }
        usort($out, fn ($a, $b) => [$b['models'], $a['name']] <=> [$a['models'], $b['name']]);
        return $out;
    }

    /** In-stock products for Google's product list (name up to 58 characters), linked to the SEO page when there is one. */
    public static function products(array $pages, array $items, ?string $host, bool $seoOn): array
    {
        $byKey = [];
        foreach ($pages as $p) if ($p['type'] === 'product') $byKey[$p['item']['id']] = $p['path'];
        $out = [];
        foreach ($items as $i) {
            if (!in_array($i['channel'] ?? null, ['buy', 'accessories'], true) || ($i['stock'] ?? 0) <= 0 || ($i['price'] ?? 0) <= 0) continue;
            $path = $seoOn && isset($byKey[$i['id']]) ? '/'.$byKey[$i['id']] : '/';
            $detail = array_filter([(string) ($i['storage'] ?? ''), (string) ($i['colour'] ?? ''), (string) ($i['grade'] ?? '')]);
            $out[] = ['name' => mb_substr((string) $i['name'], 0, 58), 'price' => (float) $i['price'], 'category' => (string) ($i['cat'] ?? ''),
                'description' => mb_substr(trim((string) $i['name'].($detail ? ' – '.implode(', ', $detail) : '').'. In stock now.'), 0, 1000),
                'url' => $host ? 'https://'.$host.$path : null, 'channel' => $i['channel']];
        }
        usort($out, fn ($a, $b) => [$a['channel'], $a['name']] <=> [$b['channel'], $b['name']]);
        return $out;
    }
}
