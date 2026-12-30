<?php

namespace App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Theme Shop (brief 14 Dec 03:48), built on the existing theme gallery (RaStorefrontThemes) and private preview.
 * - Super Admin lists themes, sets their filters and pins a version.
 * - One exact design per shop: a claim is unique per theme and per shop, so two shops can never hold the same design.
 * - One branding draft per shop (logo, colour, font) is applied to every preview; text stays readable.
 * - "Use this theme" claims the design, records a sandbox site and sets the existing draft. It never publishes.
 */
final class RaThemeShop
{
    public const FILTERS = [
        'retail_repair' => 'Retail Repair', 'retail_website' => 'Retail Website', 'trade_website' => 'Trade Website',
        'trade_parts' => 'Trade Parts', 'trade_devices' => 'Trade Devices', 'accessories_only' => 'Accessories Only',
        'accessories_parts' => 'Accessories & Parts', 'accessories_devices' => 'Accessories & Devices', 'all_in_one' => 'Devices, Accessories & Parts',
    ];

    /** The sections a design's live demo shows, by its shop type; null keeps the standard four-section website. */
    private const DEMO_SECTIONS = [
        'all_in_one' => ['buy', 'accessories', 'parts'],
        'accessories_parts' => ['accessories', 'parts'],
        'accessories_devices' => ['buy', 'accessories'],
        'accessories_only' => ['accessories'],
    ];
    private const DEFAULT_FILTERS = ['retail' => ['retail_repair', 'retail_website'], 'trade' => ['trade_website']];

    public static function enabled(): bool
    {
        return RaStorefrontThemes::enabled() && (bool) config('ra_storefront_themes.shop_enabled') && Schema::hasTable('ra_theme_claims');
    }

    /** Every theme slug with its catalogue settings and the version the gallery shows. */
    public static function catalogue(bool $listedOnly = true, ?int $shop = null): array
    {
        $rows = DB::table('ra_theme_catalogue')->get()->keyBy('slug');
        $claims = self::activeClaims(DB::table('ra_theme_claims as c'), 'c.')->join('ra_shops as s', 's.id', '=', 'c.ra_shop_id')
            ->get(['c.*', 's.name as shop_name'])->keyBy('theme_slug');
        $bySlug = [];
        foreach (RaStorefrontThemes::all() as $t) $bySlug[$t['slug']][] = $t;   // newest first
        $out = [];
        foreach ($bySlug as $slug => $versions) {
            $row = $rows->get($slug);
            $shown = null;
            if ($row && $row->pinned_version) foreach ($versions as $v) if ($v['version'] === $row->pinned_version) $shown = $v;
            if (!$shown) foreach ($versions as $v) if ($v['status'] === 'ready') { $shown = $v; break; }
            $shown ??= $versions[0];
            $listed = $row ? (bool) $row->listed : true;
            if ($listedOnly && (!$listed || !RaStorefrontThemes::allowed($shown, $shop))) continue;
            $filters = $row && $row->filters !== null ? array_values(array_intersect(json_decode($row->filters, true) ?: [], array_keys(self::FILTERS)))
                : ($shown['filters'] ?: self::DEFAULT_FILTERS[$shown['category']]);
            $claim = $claims->get($slug);
            $out[$slug] = $shown + ['filter_keys' => $filters, 'listed' => $listed, 'pinned' => $row?->pinned_version,
                'versions' => array_column($versions, 'version'), 'claim' => $claim];
        }
        // The design made for this shop comes first.
        uasort($out, fn ($a, $b) => [empty($a['only_shops']), $a['category'], $a['name'], $a['slug']] <=> [empty($b['only_shops']), $b['category'], $b['name'], $b['slug']]);
        return $out;
    }

    /** The shop's own design (sold to it). A design it is only holding during checkout is not counted. */
    public static function claimOf(int $shop): ?object
    {
        $q = DB::table('ra_theme_claims')->where('ra_shop_id', $shop);
        if (Schema::hasColumn('ra_theme_claims', 'status')) $q->where('status', 'sold');
        return $q->orderByDesc('id')->first();
    }

    /** Claims that still count: sold designs and checkout holds that have not run out. */
    public static function activeClaims($query, string $prefix = '')
    {
        if (!Schema::hasColumn('ra_theme_claims', 'status')) return $query;
        return $query->where(fn ($q) => $q->where($prefix.'status', 'sold')->orWhere($prefix.'hold_expires_at', '>', now()));
    }

    /** The shop that owns or is buying a design right now, if any. */
    public static function ownerOf(string $slug): ?int
    {
        $id = self::activeClaims(DB::table('ra_theme_claims')->where('theme_slug', $slug))->value('ra_shop_id');
        return $id ? (int) $id : null;
    }

    public static function demoUrl(array $t): string
    {
        $path = route('ra.theme-demo', [$t['slug'], $t['version']], false);
        $domain = trim((string) config('ra_storefront_themes.demo_domain'), '.');
        return $domain !== '' ? 'https://'.$t['slug'].'.'.$domain.$path : url($path);
    }

    public static function siteHost(int $shop): string
    {
        // A shop whose own testweb.<domain> is set up previews its designs there (signup for existing domains, 17 Dec 2026).
        if (\App\Services\RaExistingDomainSetup::installed()) {
            $testweb = DB::table('ra_hosting_setups')->where('ra_shop_id', $shop)->where('status', 'done')->whereNotNull('testweb_host')->orderByDesc('id')->value('testweb_host');
            if ($testweb) return $testweb;
        }
        $slug = Str::slug((string) DB::table('ra_shops')->where('id', $shop)->value('slug')) ?: 'shop-'.$shop;
        $slug = substr($slug, 0, 50);
        $domain = trim((string) config('ra_storefront_themes.sites_domain'), '.');
        return $domain !== '' ? $slug.'.'.$domain : $slug;
    }

    // ---------- Branding ----------

    /** The shop's branding draft, resolved: logo URL, button colour (made readable), font stack. */
    public static function branding(int $shop): array
    {
        $b = DB::table('ra_theme_branding')->where('ra_shop_id', $shop)->first();
        $websiteLogo = (string) DB::table('ra_shops')->where('id', $shop)->value('logo_path');
        $source = $b->logo_source ?? 'website';
        $logoPath = $source === 'upload' ? ($b->logo_path ?? null) : ($source === 'website' && $websiteLogo !== '' ? $websiteLogo : null);
        $mode = $b->colour_mode ?? 'theme';
        $wanted = $mode === 'manual' ? ($b->primary ?? null) : ($mode === 'logo' && $logoPath ? (self::logoPalette($shop, $logoPath)['accent'] ?? null) : null);
        $primary = $wanted ? self::readable($wanted) : null;
        $font = $b->font ?? 'theme';
        return ['logo_source' => $source, 'logo_path' => $logoPath, 'logo_url' => $logoPath ? url('/website-media/'.$logoPath) : null,
            'has_website_logo' => $websiteLogo !== '', 'colour_mode' => $mode, 'wanted' => $wanted, 'primary' => $primary,
            'adjusted' => $wanted && $primary && strtolower($wanted) !== strtolower($primary),
            'font' => isset(RaAppearance::FONTS[$font]) ? $font : 'theme', 'saved' => (bool) $b];
    }

    /** Darkens a colour until white text on it passes WCAG AA (4.5:1), keeping its hue. */
    public static function readable(string $hex): string
    {
        $hex = strtolower($hex);
        for ($i = 0; $i < 20 && RaAppearance::contrast('#ffffff', $hex) < RaAppearance::MIN_CONTRAST; $i++) $hex = RaAppearance::mix($hex, '#000000', 0.08);
        return $hex;
    }

    public function saveBranding(int $shop, int $actor, array $in, ?UploadedFile $logo): array
    {
        $source = in_array($in['logo_source'] ?? '', ['website', 'upload', 'none'], true) ? $in['logo_source'] : 'website';
        $mode = in_array($in['colour_mode'] ?? '', ['theme', 'logo', 'manual'], true) ? $in['colour_mode'] : 'theme';
        $primary = strtolower(trim((string) ($in['primary'] ?? '')));
        if ($mode === 'manual' && !preg_match('/^#[0-9a-f]{6}$/', $primary)) throw ValidationException::withMessages(['primary' => 'Choose a colour.']);
        $font = (string) ($in['font'] ?? 'theme');
        if ($font !== 'theme' && !isset(RaAppearance::FONTS[$font])) throw ValidationException::withMessages(['font' => 'Choose a font from the list.']);
        $current = DB::table('ra_theme_branding')->where('ra_shop_id', $shop)->first();
        $path = $current->logo_path ?? null;
        if ($logo) $path = $this->storeLogo($shop, $logo);
        if ($source === 'upload' && !$path) throw ValidationException::withMessages(['logo' => 'Upload a logo, or use your website logo.']);
        if ($source === 'website' && !DB::table('ra_shops')->where('id', $shop)->value('logo_path')) {
            throw ValidationException::withMessages(['logo_source' => 'Your website has no logo yet. Upload one here instead.']);
        }
        if ($mode === 'logo' && $source === 'none') throw ValidationException::withMessages(['colour_mode' => 'Choose a logo to match colours from.']);
        DB::table('ra_theme_branding')->updateOrInsert(['ra_shop_id' => $shop], ['logo_source' => $source, 'logo_path' => $path, 'colour_mode' => $mode,
            'primary' => $mode === 'manual' ? $primary : null, 'font' => $font, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => $current->created_at ?? now()]);
        return self::branding($shop);
    }

    private function storeLogo(int $shop, UploadedFile $file): string
    {
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$file->getMimeType()] ?? null;
        if (!$file->isValid() || $file->getSize() > 1024 * 1024 || !$ext || !@getimagesize($file->getRealPath())) {
            throw ValidationException::withMessages(['logo' => 'Use a PNG, JPG or WebP image under 1 MB.']);
        }
        $name = 'themelogo-'.Str::lower(Str::random(16)).'.'.$ext;
        Storage::disk('local')->putFileAs('website-media/'.$shop, $file, $name);
        return $shop.'/'.$name;
    }

    private static function logoPalette(int $shop, string $path): ?array
    {
        if (!preg_match('#^'.$shop.'/[a-z]+-[a-z0-9]{16}\.(png|jpg|webp)$#', $path) || !function_exists('imagecreatefromstring')) return null;
        $file = 'website-media/'.$path;
        if (!Storage::disk('local')->exists($file)) return null;
        $img = @imagecreatefromstring((string) Storage::disk('local')->get($file));
        return $img ? RaAppearance::paletteFromImage($img) : null;
    }

    /** CSS added to a theme page for the branding draft. Only the variables the theme names are set. */
    public static function css(array $theme, array $b): string
    {
        $vars = [];
        if ($b['primary'] && ($theme['branding']['primary'] ?? null)) {
            $vars[] = $theme['branding']['primary'].':'.$b['primary'];
            if ($theme['branding']['dark'] ?? null) $vars[] = $theme['branding']['dark'].':'.RaAppearance::mix($b['primary'], '#000000', 0.25);
            if ($theme['branding']['tint'] ?? null) $vars[] = $theme['branding']['tint'].':'.RaAppearance::mix($b['primary'], '#ffffff', 0.88);
        }
        $css = $vars ? ':root{'.implode(';', $vars).'}' : '';
        if ($b['font'] !== 'theme') $css .= 'body,button,input,select,textarea{font-family:'.RaAppearance::FONTS[$b['font']][1].'}';
        if ($b['logo_url']) {
            $u = str_replace(['"', '\\', "\n", ')'], '', $b['logo_url']);
            $css .= '.logo::before{content:"";display:inline-block;width:1.6em;height:1.6em;margin-right:.35em;vertical-align:middle;background:url("'.$u.'") center/contain no-repeat}';
            // A wide logo already carries the shop's name, so it stands alone. The link keeps its name for screen readers.
            if (!empty($theme['wide_logo'])) $css .= '.logo{font-size:0!important}.logo::before{display:block;width:var(--logo-w,190px);height:var(--logo-h,58px);margin:0;background-position:left center}';
        }
        return $css === '' ? '' : '<style id="ra-theme-branding">'.$css.'</style>';
    }

    // ---------- Use this theme ----------

    /**
     * Claims the design for this shop, records its sandbox site and sets it as the shop's chosen theme.
     * Repeating it changes nothing. Never publishes and never touches the live site.
     */
    public function useTheme(int $shop, int $actor, array $t): array
    {
        if ($t['status'] !== 'ready' || !RaStorefrontThemes::allowed($t, $shop) || !RaStorefrontThemes::template($t)) throw ValidationException::withMessages(['theme' => 'That theme is not available yet.']);
        $own = self::claimOf($shop);
        if ($own && $own->theme_slug !== $t['slug']) {
            throw ValidationException::withMessages(['theme' => 'Your shop already has its own design. Changing to another design is not available yet.']);
        }
        try {
            DB::transaction(function () use ($shop, $actor, $t, $own) {
                if (!$own) DB::table('ra_theme_claims')->insert(['theme_slug' => $t['slug'], 'ra_shop_id' => $shop, 'version' => $t['version'],
                    'claimed_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                $host = self::siteHost($shop);
                $snapshot = json_encode(self::branding($shop));
                $site = DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->first();
                if ($site) DB::table('ra_theme_sites')->where('id', $site->id)->update(['theme_slug' => $t['slug'], 'version' => $t['version'], 'branding' => $snapshot, 'updated_at' => now()]);
                else DB::table('ra_theme_sites')->insert(['ra_shop_id' => $shop, 'theme_slug' => $t['slug'], 'version' => $t['version'], 'subdomain' => $host,
                    'status' => 'sandbox', 'branding' => $snapshot, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                // Reuses the existing choose step: the theme becomes the shop's draft. Publishing stays a separate owner action.
                DB::table('ra_shop_themes')->updateOrInsert(['ra_shop_id' => $shop], ['draft_theme' => $t['slug'], 'draft_version' => $t['version'],
                    'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
                DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $own ? 'themes.use_repeated' : 'themes.claimed',
                    'details' => json_encode(['theme' => $t['slug'], 'version' => $t['version'], 'site' => $host]), 'created_at' => now(), 'updated_at' => now()]);
            });
        } catch (UniqueConstraintViolationException) {
            // Another shop claimed it first (or this shop's own claim raced with itself).
            $mine = self::claimOf($shop);
            if (!$mine || $mine->theme_slug !== $t['slug']) throw ValidationException::withMessages(['theme' => 'Sorry, this design has just been taken by another shop.']);
        }
        return ['claim' => self::claimOf($shop), 'site' => DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->first()];
    }

    // ---------- Super Admin ----------

    public function saveCatalogue(string $slug, int $actor, bool $listed, array $filters, ?string $pinned): void
    {
        $versions = array_column(array_filter(RaStorefrontThemes::all(), fn ($t) => $t['slug'] === $slug), 'version');
        if (!$versions) throw ValidationException::withMessages(['slug' => 'Unknown theme.']);
        if ($pinned !== null && $pinned !== '' && !in_array($pinned, $versions, true)) throw ValidationException::withMessages(['pinned_version' => 'Pick a version that exists.']);
        $filters = array_values(array_intersect($filters, array_keys(self::FILTERS)));
        if (!$filters) throw ValidationException::withMessages(['filters' => 'Pick at least one filter so shops can find the theme.']);
        $before = DB::table('ra_theme_catalogue')->where('slug', $slug)->first();
        DB::table('ra_theme_catalogue')->updateOrInsert(['slug' => $slug], ['listed' => $listed, 'filters' => json_encode($filters),
            'pinned_version' => $pinned ?: null, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => $before->created_at ?? now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'themes.catalogue_saved',
            'details' => json_encode(['slug' => $slug, 'listed' => $listed, 'filters' => $filters, 'pinned' => $pinned ?: null,
                'before' => $before ? ['listed' => (bool) $before->listed, 'filters' => json_decode((string) $before->filters, true), 'pinned' => $before->pinned_version] : null]),
            'created_at' => now(), 'updated_at' => now()]);
    }

    // ---------- Demo sample data ----------

    /** Sections a trade parts demo shows: a parts supplier has no Sell or Repair section. */
    public const DEMO_PARTS_SECTIONS = ['buy', 'accessories', 'parts'];

    /** Sections for a design's demo: parts suppliers and the combined shop types show only what that kind of shop sells. */
    public static function demoSections(array $theme): ?array
    {
        $filters = $theme['filter_keys'] ?? $theme['filters'] ?? [];
        foreach (self::DEMO_SECTIONS as $filter => $sections) if (in_array($filter, $filters, true)) return $sections;
        return self::showsParts($theme) ? self::DEMO_PARTS_SECTIONS : null;
    }

    /** Whether a gallery design is for parts suppliers, so its demo shows the trade Parts page. */
    public static function showsParts(array $theme): bool
    {
        return ($theme['category'] ?? '') === 'trade' && in_array('trade_parts', $theme['filter_keys'] ?? $theme['filters'] ?? [], true);
    }

    /** Sample shop for public demos. Nothing here belongs to a real shop. */
    public static function sampleFields(bool $parts = false, ?array $sections = null): array
    {
        $branch = ['id' => 1, 'name' => 'High Street', 'address' => '1 Sample Street, Sampletown, SA1 1AA', 'phone' => '01000 000000'];
        $hours = 'Mon–Sat 9:00–17:30, Sun closed';
        return ['profile' => ['name' => 'Sample Phone Repairs', 'mainBranchId' => 1, 'branches' => [$branch, ['id' => 2, 'name' => 'Market Hall',
                'address' => '2 Example Road, Sampletown, SA2 2BB', 'phone' => '01000 000001']],
            'main_branch' => ['name' => 'High Street', 'address' => $branch['address'], 'phone' => $branch['phone'], 'hours_text' => $hours],
            'warranty' => '6-month warranty on repairs (sample)', 'sample' => true,
            // Sample giveaway banner: no entry page in a demo (url empty), the button says entries are off.
            'giveaway' => ['title' => 'Win a refurbished phone (sample)', 'prizes' => '1 sample phone for a local winner and 2 sample accessory bundles UK-wide',
                'endsAt' => '31 January 2027, 23:59', 'url' => '']] + ($sections !== null ? ['websiteSections' => $sections] : ($parts ? ['websiteSections' => self::DEMO_PARTS_SECTIONS] : [])),
            'headline' => 'Life happens. Get connected again.', 'intro' => 'A live demo with sample products and prices. Nothing here can be ordered.', 'canQuote' => false];
    }

    public static function sampleItems(bool $parts = false): array
    {
        $phone = fn ($id, $name, $brand, $gb, $colour, $grade, $price) => ['id' => 'stock-'.$id, 'channel' => 'buy', 'modelId' => $id, 'name' => $name, 'brand' => $brand,
            'cat' => 'Phones', 'price' => $price, 'stock' => 2, 'branchStock' => (object) ['1' => 2], 'serialized' => true, 'storage' => $gb.'GB', 'colour' => $colour,
            'grade' => $grade, 'compatibleDevices' => [], 'universal' => true, 'models' => []];
        $acc = fn ($id, $name, $price) => ['id' => 'stock-'.$id, 'channel' => 'accessories', 'modelId' => null, 'name' => $name, 'brand' => 'Sample', 'cat' => 'Accessories',
            'price' => $price, 'stock' => 10, 'branchStock' => (object) ['1' => 10], 'serialized' => false, 'storage' => '', 'colour' => null, 'grade' => null,
            'compatibleDevices' => [], 'universal' => true, 'models' => []];
        $repair = fn ($id, $name, $brand, $services) => ['id' => 'repair-'.$id, 'channel' => 'repair', 'repairOffers' => [], 'name' => $name, 'cat' => 'Phones', 'brand' => $brand,
            'services' => array_map(fn ($s) => [$s[0], $s[1], 'wrench'], $services), 'branchRepairPrices' => (object) array_combine(array_column($services, 0),
                array_map(fn ($s) => (object) ['1' => (int) round($s[1] * 100)], $services))];
        $part = fn ($id, $name, $cat, $price, $models) => ['id' => 'stock-'.$id, 'channel' => 'parts', 'name' => $name, 'cat' => $cat, 'price' => $price,
            'stock' => 25, 'branchStock' => (object) ['1' => 25], 'models' => $models, 'modelIds' => [], 'universal' => !$models];
        // Trade-in (Sell) sample offers: one row per model, storage and condition, the shape StorefrontCatalogue sends.
        $conditions = [1 => ['Excellent', ['Like new, no visible marks', 'Everything works']], 2 => ['Good', ['Light signs of use', 'Everything works']],
            3 => ['Faulty', ['Cracked screen or other faults', 'Still powers on']]];
        $sell = function (int $model, string $name, string $brand, string $cat, array $prices) use ($conditions): array {
            $rows = [];
            foreach ($prices as $gb => $byCondition) foreach ($byCondition as $cid => $price) {
                $rows[] = ['id' => 'sell-'.$model.$gb.$cid, 'channel' => 'sell', 'modelId' => $model, 'name' => $name, 'brand' => $brand, 'cat' => $cat,
                    'storage' => $gb.'GB', 'memory' => '', 'colour' => null, 'conditionId' => $cid, 'condition' => $conditions[$cid][0],
                    'conditionBullets' => $conditions[$cid][1], 'price' => $price, 'offerVersion' => 'sample', 'grade' => $conditions[$cid][0]];
            }
            return $rows;
        };
        $trade = [
            ...$sell(401, 'Sample Phone 12', 'Samplecorp', 'Phones', [128 => [1 => 240.00, 2 => 200.00, 3 => 80.00], 256 => [1 => 280.00, 2 => 235.00, 3 => 95.00]]),
            ...$sell(402, 'Sample Phone 11', 'Samplecorp', 'Phones', [64 => [1 => 150.00, 2 => 120.00, 3 => 45.00]]),
            ...$sell(403, 'Demo Galaxy S', 'Demofone', 'Phones', [256 => [1 => 210.00, 2 => 170.00, 3 => 60.00]]),
            ...$sell(404, 'Sample Tab 10', 'Samplecorp', 'Tablets', [64 => [1 => 120.00, 2 => 95.00, 3 => 35.00]]),
        ];
        $parts = $parts ? [
            $part(301, 'Sample Phone 12 screen assembly', 'Screens', 64.80, ['Sample Phone 12']),
            $part(302, 'Sample Phone 12 battery', 'Batteries', 21.60, ['Sample Phone 12']),
            $part(303, 'Demo Galaxy S charging port flex', 'Charging ports', 14.40, ['Demo Galaxy S']),
            $part(304, 'Sample adhesive strips (pack of 10)', 'Tools and adhesives', 6.00, []),
            $part(305, 'Sample Phone 13 Pro screen assembly', 'Screens', 118.80, ['Sample Phone 13 Pro']), $part(306, 'Sample Phone 11 battery', 'Batteries', 18.00, ['Sample Phone 11']),
            $part(307, 'Demo Galaxy S back glass', 'Housings', 16.80, ['Demo Galaxy S']), $part(308, 'Sample Phone 12 rear camera', 'Cameras', 38.40, ['Sample Phone 12']),
            $part(309, 'Sample screwdriver set', 'Tools and adhesives', 13.20, []),
        ] : [];
        return [...$parts,
            $phone(101, 'Sample Phone 12', 'Samplecorp', 128, 'Black', 'A', 349.00), $phone(102, 'Sample Phone 11', 'Samplecorp', 64, 'White', 'B', 249.00),
            $phone(103, 'Demo Galaxy S', 'Demofone', 256, 'Blue', 'A', 399.00),
            ['cat' => 'Cables'] + $acc(201, 'Sample USB-C cable 1m', 9.99), ['cat' => 'Cases'] + $acc(202, 'Sample clear case', 14.99), ['cat' => 'Chargers'] + $acc(203, 'Sample 20W charger', 19.99),
            $repair(101, 'Sample Phone 12', 'Samplecorp', [['Screen replacement', 129.00], ['Battery replacement', 69.00]]),
            $repair(103, 'Demo Galaxy S', 'Demofone', [['Screen replacement', 149.00], ['Charging port', 59.00]]),
            // A fuller shop, so each design can be judged with a realistic amount on the page.
            ...array_map(fn ($p) => ['cat' => $p[7] ?? 'Mobile Phones'] + $phone(...array_slice($p, 0, 7)), [
                [104, 'Sample Phone 13 Pro', 'Samplecorp', 256, 'Gold', 'A', 529.00], [105, 'Demo Galaxy S Lite', 'Demofone', 128, 'Green', 'B', 189.00],
                [106, 'Example One', 'Examply', 128, 'Red', 'A', 279.00], [107, 'Example Fold', 'Examply', 512, 'Purple', 'A', 749.00],
                [108, 'Sample Phone SE', 'Samplecorp', 64, 'White', 'C', 99.00], [109, 'Sample Tab 10', 'Samplecorp', 64, 'Silver', 'A', 199.00, 'Tablets'],
                [110, 'Demo Book 14', 'Demofone', 512, 'Silver', 'A', 599.00, 'Laptops'], [111, 'Sample Watch 4', 'Samplecorp', 32, 'Black', 'B', 119.00, 'Smartwatches']]),
            ...array_map(fn ($a) => ['cat' => $a[3], 'brand' => $a[4]] + $acc($a[0], $a[1], $a[2]), [
                [204, 'Sample leather case', 24.99, 'Cases', 'Samplecorp'], [205, 'Demo rugged case', 19.99, 'Cases', 'Demofone'], [206, 'Sample glass protector', 9.99, 'Screen Protectors', 'Samplecorp'],
                [207, 'Demo 45W charger', 29.99, 'Chargers', 'Demofone'], [208, 'Example over-ear headphones', 59.99, 'Audio', 'Examply'], [209, 'Example braided cable 2m', 12.99, 'Cables', 'Examply'],
                [210, 'Example 10,000mAh power bank', 27.99, 'Power Banks', 'Examply']]),
            ...array_map(fn ($p) => ['cat' => $p[4] ?? 'Mobile Phones'] + $repair(...array_slice($p, 0, 4)), [
                [104, 'Sample Phone 13 Pro', 'Samplecorp', [['Screen replacement', 189.00], ['Battery replacement', 79.00], ['Back glass', 99.00], ['Camera repair', 89.00]]],
                [105, 'Demo Galaxy S Lite', 'Demofone', [['Screen replacement', 109.00], ['Charging port', 49.00]]],
                [106, 'Example One', 'Examply', [['Screen replacement', 119.00], ['Water damage check', 25.00]]],
                [109, 'Sample Tab 10', 'Samplecorp', [['Screen replacement', 99.00], ['Battery replacement', 75.00]], 'Tablets'],
                [110, 'Demo Book 14', 'Demofone', [['Screen replacement', 219.00], ['Battery replacement', 95.00]], 'Laptops']]),
            ...$trade,
        ];
    }
}
