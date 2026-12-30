<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Website theme gallery. Themes are folders with a manifest (see resources/storefront-themes/README.md), so new
 * designs appear without POS code changes. Every theme uses the same storefront contract and the shop's own data.
 */
final class RaStorefrontThemes
{
    public const CONTRACT = 'ra-storefront-v1';
    public const CATEGORIES = ['retail' => 'Retail', 'trade' => 'Trade'];
    /** Built-in templates a manifest may point at instead of shipping its own file. */
    private const CORE = ['core:dedicated-shop' => 'views/ra/website/dedicated-shop.html'];

    public static function enabled(): bool
    {
        return (bool) config('ra_storefront_themes.enabled') && Schema::hasTable('ra_shop_themes');
    }

    public static function publishEnabled(): bool
    {
        return self::enabled() && ((bool) config('ra_storefront_themes.publish_enabled') || RaWebsiteLive::enabled());
    }

    /** All valid themes, newest version first within each slug. Invalid manifests are skipped, never fatal. */
    public static function all(): array
    {
        $root = rtrim((string) config('ra_storefront_themes.path'), '/');
        $out = [];
        foreach (glob($root.'/*/*/manifest.json') ?: [] as $file) {
            $t = self::read($file);
            if ($t) $out[$t['slug'].'@'.$t['version']] = $t;
        }
        uasort($out, fn ($a, $b) => [$a['category'], $a['name'], self::sortableVersion($b['version'])] <=> [$b['category'], $b['name'], self::sortableVersion($a['version'])]);
        return $out;
    }

    /** Latest version of each theme, for the gallery. */
    public static function gallery(): array
    {
        $seen = [];
        foreach (self::all() as $t) if (!isset($seen[$t['slug']])) $seen[$t['slug']] = $t;
        return array_values($seen);
    }

    public static function find(string $slug, string $version): ?array
    {
        return self::all()[$slug.'@'.$version] ?? null;
    }

    public static function template(array $theme): ?string
    {
        if ($theme['status'] !== 'ready') return null;
        $path = self::CORE[$theme['template']] ?? null;
        $file = $path ? resource_path($path) : $theme['dir'].'/'.$theme['template'];
        $html = is_file($file) ? file_get_contents($file) : false;
        if ($html === false || !str_contains($html, '__RA_NONCE__') || !str_contains($html, '__RA_COPY_JSON__')) return null;
        if (!empty($theme['skin'])) $html = self::withSkin($html, $theme);
        return !empty($theme['layout']) || !empty($theme['look']) ? self::withLayout($html, $theme) : $html;
    }

    /** "Your website look" designs are made for one shop and only that shop may see or use them. */
    public static function allowed(array $theme, ?int $shop): bool
    {
        return empty($theme['only_shops']) || ($shop && in_array($shop, $theme['only_shops'], true));
    }

    /**
     * A skinned design reuses the approved storefront (same pages, booking, checkout and delivery rules) and changes
     * only its look: the shared skin base, then the design's own skin, both added before </head>. Branding added later wins.
     */
    private static function withSkin(string $html, array $theme): string
    {
        $css = '';
        // Bundled open-licence fonts (_fonts/README.md), placed in the page: a design never loads anything from another site.
        foreach ($theme['fonts'] ?? [] as $font) {
            $file = dirname($theme['dir'], 2).'/_fonts/'.$font.'.woff2';
            if (is_file($file)) $css .= "@font-face{font-family:'T {$font}';font-display:swap;src:url(data:font/woff2;base64,".base64_encode((string) file_get_contents($file)).") format('woff2')}";
        }
        $kit = !empty($theme['layout']) || !empty($theme['look']) ? [dirname($theme['dir'], 2).'/_layout-kit.css'] : [];
        if (!empty($theme['look'])) $kit[] = dirname($theme['dir'], 2).'/_own-look.css';
        if (!empty($theme['look_plus'])) $kit[] = dirname($theme['dir'], 2).'/_own-look-plus.css';
        foreach ([dirname($theme['dir'], 2).'/_skin-base.css', ...$kit, $theme['dir'].'/'.$theme['skin']] as $file) {
            if (is_file($file)) $css .= (string) file_get_contents($file);
        }
        $css = str_ireplace(['</style', '<script', '@import'], '', $css);
        if ($css === '') return $html;
        $style = '<style id="ra-theme-skin">'.$css.'</style>';
        $at = strpos($html, '</head>');   // not preg_replace: CSS such as content:'\\201C' would be read as a back-reference
        return $at === false ? $style.$html : substr($html, 0, $at).$style.substr($html, $at);
    }

    /**
     * A design with its own layout replaces the header, home page, product cards and footer of the approved storefront.
     * Catalogue data, booking, basket, checkout and accounts stay in the core template.
     */
    private static function withLayout(string $html, array $theme): string
    {
        $root = dirname($theme['dir'], 2);
        // A "Your website look" design is only a list of sections and words (look.js); _own-look.js draws them.
        $files = !empty($theme['look']) ? [$root.'/_layout-kit.js', $theme['dir'].'/'.$theme['look'], $root.'/_own-look.js', ...(!empty($theme['look_plus']) ? [$root.'/_own-look-plus.js'] : [])] : [$root.'/_layout-kit.js', $theme['dir'].'/'.$theme['layout']];
        $js = '';
        foreach ($files as $file) {
            if (!is_file($file)) return $html;
            $js .= file_get_contents($file)."\n";
        }
        if (stripos($js, '</script') !== false) return $html;
        // The catalogue may already have drawn the page once: draw it again with this layout.
        $script = '<script nonce="__RA_NONCE__">'.$js."\nif(document.querySelector('#main'))rerender();</script>";
        $at = strrpos($html, '</body>');
        return $at === false ? $html : substr($html, 0, $at).$script.substr($html, $at);
    }

    public static function choice(int $shop): ?object
    {
        return Schema::hasTable('ra_shop_themes') ? DB::table('ra_shop_themes')->where('ra_shop_id', $shop)->first() : null;
    }

    /** Template of the theme this shop has published, or null for the standard design. */
    public static function publishedTemplate(int $shop): ?string
    {
        if (!self::publishEnabled()) return null;
        $c = self::choice($shop);
        if (!$c || !$c->published_theme) return null;
        $t = self::find((string) $c->published_theme, (string) $c->published_version);
        return $t && self::allowed($t, $shop) ? self::template($t) : null;
    }

    /** Store sections a design can declare in its manifest ("sections"). */
    public const SECTIONS = ['parts', 'accessories', 'phones'];

    private static function read(string $file): ?array
    {
        $m = json_decode((string) file_get_contents($file), true);
        if (!is_array($m)) return null;
        $dir = dirname($file);
        $slug = (string) ($m['slug'] ?? '');
        $version = (string) ($m['version'] ?? '');
        if (!preg_match('/^[a-z0-9][a-z0-9-]{1,58}$/', $slug) || basename(dirname($dir)) !== $slug) return null;
        if (!preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}$/', $version) || basename($dir) !== $version) return null;
        if (!isset(self::CATEGORIES[$m['category'] ?? '']) || ($m['contract'] ?? '') !== self::CONTRACT) return null;
        $template = (string) ($m['template'] ?? '');
        if (!isset(self::CORE[$template]) && !preg_match('/^[a-z0-9-]+\.html$/', $template)) return null;
        // A design that needs a feature switch (for now only the Accessories theme) is not listed while that switch is off.
        if (($m['feature'] ?? null) === 'accessories_theme' && !RaAccessoriesTheme::flagOn()) return null;
        // SPT Manchester design set (18 Dec 2026): five trade designs, hidden until RA_SPT_DESIGNS_ENABLED is switched on.
        if (($m['feature'] ?? null) === 'spt_trade_designs' && !config('ra_storefront_themes.spt_designs_enabled')) return null;
        // Designs with their own layout (22 Dec 2026): hidden until the owner has seen them.
        if (($m['feature'] ?? null) === 'layout_designs' && !config('ra_storefront_themes.layout_designs_enabled')) return null;
        // "Your website look" (26 Dec 2026): one design per shop, matched to its current website.
        $only = array_values(array_filter(array_map('intval', (array) ($m['only_shops'] ?? [])), fn ($id) => $id > 0));
        // A design made before its shop had a POS has no shop number yet: RA_OWN_LOOK_SHOPS gives it one. Until then nobody sees it.
        if (($m['feature'] ?? null) === 'own_look' && !$only) $only = self::ownLookShop($slug);
        if (($m['feature'] ?? null) === 'own_look' && (!config('ra_storefront_themes.own_look_enabled') || !$only)) return null;
        $modes = array_values(array_intersect(RaAccessoriesTheme::MODES, array_map('strval', (array) ($m['pricing_modes'] ?? []))));
        // Optional store sections the design has (Parts, Accessories, Phones); the shop admin switches each on or off.
        $sections = array_values(array_unique(array_intersect(array_map('strval', (array) ($m['sections'] ?? [])), self::SECTIONS)));
        $fonts = array_slice(array_values(array_filter(array_map('strval', (array) ($m['fonts'] ?? [])), fn ($f) => (bool) preg_match('/^[a-z0-9-]{2,40}$/', $f))), 0, 3);
        $look = isset(self::CORE[$template]) && ($m['look'] ?? null) === 'look.js' ? 'look.js' : null;
        // Extra sections and the wide logo for designs that ask for them; the others keep the page they had.
        $plus = $look ? array_filter(['look_plus' => ($m['look_plus'] ?? null) === true, 'wide_logo' => ($m['wide_logo'] ?? null) === true]) : [];
        return ($only ? ['only_shops' => $only] : []) + ($look ? ['look' => $look] : []) + $plus + ($fonts ? ['fonts' => $fonts] : []) + ($modes ? ['pricing_modes' => $modes] : []) + ($sections ? ['sections' => $sections] : []) + [
            'slug' => $slug, 'version' => $version, 'category' => $m['category'], 'template' => $template, 'dir' => $dir,
            'name' => mb_substr(trim((string) ($m['name'] ?? $slug)), 0, 60), 'description' => mb_substr(trim((string) ($m['description'] ?? '')), 0, 300),
            'source' => mb_substr(trim((string) ($m['source'] ?? '')), 0, 200), 'status' => ($m['status'] ?? '') === 'ready' ? 'ready' : 'packaging',
            // Theme Shop (optional): gallery filters, the CSS variables branding may set, and a full-page thumbnail image.
            'filters' => array_values(array_intersect(array_map('strval', (array) ($m['filters'] ?? [])), array_keys(RaThemeShop::FILTERS))),
            'branding' => array_filter(array_intersect_key((array) ($m['branding'] ?? []), array_flip(['primary', 'dark', 'tint'])),
                fn ($v) => is_string($v) && preg_match('/^--[a-z][a-z0-9-]{0,30}$/', $v)),
            'thumbnail' => preg_match('/^[a-z0-9-]+\.(png|jpg|webp)$/', (string) ($m['thumbnail'] ?? '')) ? (string) $m['thumbnail'] : null,
            'thumbnail_mobile' => preg_match('/^[a-z0-9-]+\.(png|jpg|webp)$/', (string) ($m['thumbnail_mobile'] ?? '')) ? (string) $m['thumbnail_mobile'] : null,
            // Theme Store section by default (Super Admin can change it): standard (included) or premium (priced).
            'tier' => ($m['tier'] ?? '') === 'premium' ? 'premium' : 'standard',
            // Optional look-only layer on a core template (see _skin-base.css).
            'skin' => isset(self::CORE[$template]) && preg_match('/^[a-z0-9-]+\.css$/', (string) ($m['skin'] ?? '')) ? (string) $m['skin'] : null,
            // Optional page layout on a core template (see _layout-kit.js).
            'layout' => isset(self::CORE[$template]) && ($m['layout'] ?? null) === 'layout.js' ? 'layout.js' : null,
        ];
    }

    /** The shop named for one design in RA_OWN_LOOK_SHOPS ("slug:shop,slug:shop"). A slug named twice is left out. */
    private static function ownLookShop(string $slug): array
    {
        $found = [];
        foreach (explode(',', (string) config('ra_storefront_themes.own_look_shops')) as $pair) {
            if (preg_match('/^([a-z0-9-]+):([1-9]\d{0,9})$/D', trim($pair), $m) && $m[1] === $slug) $found[] = (int) $m[2];
        }
        return count($found) === 1 ? $found : [];
    }

    private static function sortableVersion(string $v): string
    {
        return implode('.', array_map(fn ($p) => str_pad($p, 3, '0', STR_PAD_LEFT), explode('.', $v)));
    }
}
