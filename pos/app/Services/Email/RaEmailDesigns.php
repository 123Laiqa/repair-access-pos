<?php

namespace App\Services\Email;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;

/**
 * Customer email designs: 30 emails, each in Classic, Modern, Minimal and Bold, with a colour per email.
 * The designs are used exactly as supplied (resources/views/emails/designs); this class only picks the view and
 * passes the shop's details, the colour helpers from the spec and, for previews, sample data.
 * Defaults (missing row): Classic, shop brand colour, transactional emails on, marketing emails off.
 */
final class RaEmailDesigns
{
    public const DESIGNS = ['classic' => 'Classic', 'modern' => 'Modern', 'minimal' => 'Minimal', 'bold' => 'Bold'];
    public const SWATCHES = ['#0F3D6E', '#2583EB', '#0F766E', '#15803D', '#B42318', '#EA580C', '#FACC15', '#111111'];
    private const DIR = 'email-templates-design';
    /** Repair status → designed email, used when RA_EMAIL_DESIGNS_SENDING is on. Unmapped statuses keep the plain email. */
    public const REPAIR_STATUS = ['pending' => 'device_checked_in', 'waiting_approval' => 'quote_ready', 'waiting_parts' => 'parts_delayed',
        'in_progress' => 'repair_in_progress', 'ready' => 'ready_for_collection', 'completed' => 'repair_completed', 'collected' => 'repair_completed'];

    public static function enabled(): bool
    {
        return (bool) config('ra_email_designs.enabled') && Schema::hasTable('ra_shop_email_settings');
    }

    public static function sendingOn(): bool
    {
        return self::enabled() && (bool) config('ra_email_designs.sending');
    }

    /** @return array<string, array> keyed by template key, in the supplied order */
    public static function templates(): array
    {
        static $t = null;
        if ($t === null) {
            $json = json_decode((string) file_get_contents(resource_path(self::DIR.'/templates.json')), true);
            $t = [];
            foreach ($json['templates'] as $row) $t[$row['key']] = $row;
        }
        return $t;
    }

    public static function groups(): array
    {
        $out = [];
        foreach (self::templates() as $k => $t) $out[$t['group']][$k] = $t;
        return $out;
    }

    public static function exists(string $key): bool
    {
        return isset(self::templates()[$key]);
    }

    public static function blocked(): array
    {
        return Schema::hasTable('ra_email_design_blocks') ? DB::table('ra_email_design_blocks')->pluck('design')->all() : [];
    }

    public static function available(): array
    {
        return array_diff_key(self::DESIGNS, array_flip(self::blocked()));
    }

    // ---- per-shop settings ------------------------------------------------------------

    /** Every email's setting for a shop, defaults filled in. */
    public static function settings(int $shop): array
    {
        return Cache::remember(self::cacheKey($shop), 600, function () use ($shop) {
            $rows = DB::table('ra_shop_email_settings')->where('ra_shop_id', $shop)->get()->keyBy('template_key');
            $out = [];
            foreach (self::templates() as $k => $t) {
                $r = $rows->get($k);
                $out[$k] = ['design' => $r->design ?? config('ra_email_designs.default_design', 'classic'), 'color' => $r->color ?? null,
                    'enabled' => $r ? (bool) $r->enabled : !$t['marketing'], 'customised' => (bool) $r];
            }
            return $out;
        });
    }

    public static function setting(int $shop, string $key): array
    {
        $s = self::settings($shop)[$key];
        // A design Super Admin turned off falls back to Classic.
        if (in_array($s['design'], self::blocked(), true)) $s['design'] = 'classic';
        return $s;
    }

    public static function save(int $shop, int $actor, string $key, string $design, ?string $color, bool $enabled): void
    {
        if (!self::exists($key)) throw ValidationException::withMessages(['template' => 'Unknown email.']);
        if (!isset(self::available()[$design])) throw ValidationException::withMessages(['design' => 'Choose one of the designs.']);
        $color = self::normaliseColor($color);
        DB::table('ra_shop_email_settings')->updateOrInsert(['ra_shop_id' => $shop, 'template_key' => $key],
            ['design' => $design, 'color' => $color, 'enabled' => $enabled, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        self::audit($shop, $actor, 'email_designs.saved', ['template' => $key, 'design' => $design, 'color' => $color, 'enabled' => $enabled]);
        self::forget($shop);
    }

    public static function applyToAll(int $shop, int $actor, string $design): void
    {
        if (!isset(self::available()[$design])) throw ValidationException::withMessages(['design' => 'Choose one of the designs.']);
        DB::transaction(function () use ($shop, $actor, $design) {
            $current = self::settings($shop);
            foreach (self::templates() as $k => $t) {
                DB::table('ra_shop_email_settings')->updateOrInsert(['ra_shop_id' => $shop, 'template_key' => $k],
                    ['design' => $design, 'color' => $current[$k]['color'], 'enabled' => $current[$k]['enabled'], 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
            }
        });
        self::audit($shop, $actor, 'email_designs.applied_to_all', ['design' => $design]);
        self::forget($shop);
    }

    public static function reset(int $shop, int $actor, ?string $key = null): void
    {
        DB::table('ra_shop_email_settings')->where('ra_shop_id', $shop)->when($key, fn ($q) => $q->where('template_key', $key))->delete();
        self::audit($shop, $actor, 'email_designs.reset', ['template' => $key ?? 'all']);
        self::forget($shop);
    }

    public static function normaliseColor(?string $color): ?string
    {
        $color = trim((string) $color);
        if ($color === '') return null;
        if (!preg_match('/^#?([0-9a-fA-F]{6})$/', $color, $m)) throw ValidationException::withMessages(['color' => 'Enter a colour like #0F3D6E.']);
        return '#'.strtoupper($m[1]);
    }

    private static function cacheKey(int $shop): string
    {
        return 'ra_email_designs_'.$shop;
    }

    private static function forget(int $shop): void
    {
        Cache::forget(self::cacheKey($shop));
    }

    // ---- colours (spec: emailColours) --------------------------------------------------

    public static function colours(string $hex): array
    {
        [$r, $g, $b] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
        $lum = function ($r, $g, $b) {
            $c = fn ($v) => ($v /= 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            return 0.2126 * $c($r) + 0.7152 * $c($g) + 0.0722 * $c($b);
        };
        $contrast = fn ($a, $b) => (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
        $L = $lum($r, $g, $b);
        $on = $contrast($L, 1.0) >= $contrast($L, $lum(17, 17, 17)) ? '#FFFFFF' : '#111111';
        $t = 0; [$ir, $ig, $ib] = [$r, $g, $b];
        while ($contrast($lum($ir, $ig, $ib), 1.0) < 4.5 && $t < 1) {
            $t += 0.05; [$ir, $ig, $ib] = [$r * (1 - $t), $g * (1 - $t), $b * (1 - $t)];
        }
        $hexOf = fn ($r, $g, $b) => sprintf('#%02X%02X%02X', round($r), round($g), round($b));
        $soft = $hexOf($r * 0.1 + 229.5, $g * 0.1 + 229.5, $b * 0.1 + 229.5);
        return ['brand_color' => strtoupper('#'.ltrim($hex, '#')), 'brand_on_color' => $on, 'brand_ink' => $hexOf($ir, $ig, $ib), 'brand_soft' => $soft];
    }

    public static function brandColor(int $shop): string
    {
        $look = class_exists(\App\Services\RaAppearance::class) && Schema::hasTable('ra_shop_appearance') ? \App\Services\RaAppearance::shopLook($shop) : null;
        $accent = $look['accent'] ?? null;
        return is_string($accent) && preg_match('/^#[0-9a-fA-F]{6}$/', $accent) ? strtoupper($accent) : config('ra_email_designs.default_color', '#0F3D6E');
    }

    // ---- shop details ------------------------------------------------------------------

    /** Logo scaled into the 200 x 52 box from the spec. Never the original size. */
    public static function fitLogo(int $w, int $h, int $boxW = 200, int $boxH = 52): array
    {
        if ($w <= 0 || $h <= 0) return [0, 0];
        $s = min($boxW / $w, $boxH / $h);
        return [max(1, (int) round($w * $s)), max(1, (int) round($h * $s))];
    }

    public static function shopVars(int $shop): array
    {
        $s = DB::table('ra_shops')->where('id', $shop)->first();
        $branchId = Schema::hasColumn('ra_shops', 'main_branch_id') ? ($s->main_branch_id ?? null) : null;
        $branch = DB::table('ra_branches')->where('ra_shop_id', $shop)->when($branchId, fn ($q) => $q->where('id', $branchId))->orderBy('id')->first();
        $address = $branch ? implode(', ', array_filter([trim((string) ($branch->address ?? '')), trim((string) ($branch->city ?? '')), trim((string) ($branch->postcode ?? ''))])) : '';
        $phones = [];
        foreach (array_unique(array_filter([trim((string) ($s->phone ?? '')), trim((string) ($branch->phone ?? ''))])) as $p) {
            $phones[] = ['label' => '', 'number' => $p, 'tel' => preg_replace('/[^0-9+]/', '', $p)];
        }
        $website = Schema::hasColumn('ra_shops', 'website_url') ? trim((string) ($s->website_url ?? '')) : '';
        [$logoUrl, $lw, $lh] = ['', 0, 0];
        $path = Schema::hasColumn('ra_shops', 'logo_path') ? (string) ($s->logo_path ?? '') : '';
        if ($path !== '' && preg_match('#^'.$shop.'/(logo-[a-z0-9]{16}\.(png|jpg|webp))$#', $path, $m) && Storage::disk('local')->exists('website-media/'.$path)) {
            $size = @getimagesizefromstring((string) Storage::disk('local')->get('website-media/'.$path));
            if ($size) {
                [$lw, $lh] = self::fitLogo((int) $size[0], (int) $size[1]);
                $logoUrl = route('ra.website.media', ['shop' => $shop, 'file' => $m[1]]);
            }
        }
        return [
            'shop_name' => (string) ($s->name ?? ''), 'shop_tagline' => '', 'shop_address' => $address,
            'shop_phones' => $phones, 'shop_email' => (string) ($s->contact_email ?? ''),
            'shop_website' => preg_replace('#^https?://#', '', rtrim($website, '/')), 'shop_website_url' => $website,
            'shop_logo_url' => $logoUrl, 'logo_width' => $lw, 'logo_height' => $lh,
            'show_shop_name_with_logo' => $logoUrl === '' || ($lh > 0 && $lw / $lh < 2.5),
            'opening_hours' => [], 'footer_note' => '', 'review_url' => Schema::hasColumn('ra_shops', 'review_url') ? (string) ($s->review_url ?? '') : '',
            'unsubscribe_url' => '',
        ];
    }

    // ---- rendering ---------------------------------------------------------------------

    public static function view(string $design, string $key): string
    {
        $v = 'emails.designs.'.$design.'.'.$key;
        return View::exists($v) ? $v : 'emails.designs.classic.'.$key;
    }

    /** Sample values for previews and test sends (all made up). */
    public static function sample(string $key): array
    {
        static $s = null;
        $s ??= json_decode((string) file_get_contents(resource_path(self::DIR.'/samples.json')), true);
        return array_merge($s['base'], $s['templates'][$key] ?? []);
    }

    /** @return array{subject:string, html:string} */
    public static function render(int $shop, string $key, array $data = [], ?string $design = null, ?string $color = null, bool $sample = false): array
    {
        if (!self::exists($key)) throw new \InvalidArgumentException('Unknown email template '.$key);
        $setting = self::setting($shop, $key);
        $design = $design && isset(self::DESIGNS[$design]) ? $design : $setting['design'];
        $color = self::normaliseColor($color ?? $setting['color']) ?? self::brandColor($shop);
        $shopVars = array_filter(self::shopVars($shop), fn ($v) => $v !== '' && $v !== [] && $v !== 0);
        $vars = array_merge($sample ? self::sample($key) : [], $shopVars, $data, self::colours($color));
        $vars['customer_first_name'] = trim((string) ($vars['customer_first_name'] ?? '')) ?: 'there';
        foreach (self::templates()[$key]['variables'] as $v) $vars[$v] ??= in_array($v, ['shop_phones', 'opening_hours', 'items', 'totals', 'articles'], true) ? [] : '';
        $vars['show_shop_name_with_logo'] = (bool) ($vars['show_shop_name_with_logo'] ?? true);
        $html = view(self::view($design, $key), $vars)->render();
        $subject = trim(Blade::render(self::templates()[$key]['subject'], $vars));
        return ['subject' => html_entity_decode($subject, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'html' => $html];
    }

    // ---- Email Management template library in the designs ----------------------------------
    // The library's templates (EmailTemplateCatalogue + shop copies) are short texts. When RA_EMAIL_TEMPLATE_DESIGNS is on,
    // each one is shown inside the shell of one of the four designs: emails/designs/{design}/_library.blade.php, made by
    // the same generator as the 30 designed emails. One design and colour per shop, kept as the '_library' settings row.

    public const LIBRARY_KEY = '_library';

    /** Inline styles for the library body, per design (from the generator's paragraph style). */
    private const LIBRARY_STYLES = [
        'classic' => ['font' => 'Arial,Helvetica,sans-serif', 'text' => '#374151', 'strong' => '#111827'],
        'modern' => ['font' => "'Segoe UI',Helvetica,Arial,sans-serif", 'text' => '#3F3F46', 'strong' => '#18181B'],
        'minimal' => ['font' => 'Helvetica,Arial,sans-serif', 'text' => '#404040', 'strong' => '#111111'],
        'bold' => ['font' => 'Arial,Helvetica,sans-serif', 'text' => '#1F2937', 'strong' => '#000000'],
    ];

    public static function libraryOn(): bool
    {
        return (bool) config('ra_email_designs.library') && Schema::hasTable('ra_shop_email_settings');
    }

    public static function librarySendingOn(): bool
    {
        return self::libraryOn() && (bool) config('ra_email_designs.library_sending');
    }

    /** The shop's design and colour for the template library. Colour null = brand colour. */
    public static function librarySetting(int $shop): array
    {
        $r = DB::table('ra_shop_email_settings')->where('ra_shop_id', $shop)->where('template_key', self::LIBRARY_KEY)->first();
        $design = $r->design ?? config('ra_email_designs.default_design', 'classic');
        if (!isset(self::available()[$design])) $design = 'classic';
        return ['design' => $design, 'color' => $r->color ?? null, 'customised' => (bool) $r];
    }

    public static function saveLibrary(int $shop, int $actor, string $design, ?string $color = null): void
    {
        if (!isset(self::available()[$design])) throw ValidationException::withMessages(['design' => 'Choose one of the designs.']);
        $color = self::normaliseColor($color);
        DB::table('ra_shop_email_settings')->updateOrInsert(['ra_shop_id' => $shop, 'template_key' => self::LIBRARY_KEY],
            ['design' => $design, 'color' => $color, 'enabled' => true, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        self::audit($shop, $actor, 'email_designs.library_saved', ['design' => $design, 'color' => $color]);
    }

    /**
     * Wrap an already sanitised and filled library body (limited tags only, see RaEmailTemplates::sanitise) in a design.
     * $design / $color override the saved choice (previews only).
     */
    public static function renderLibrary(int $shop, string $bodyHtml, string $subject, ?string $design = null, ?string $color = null, string $badge = ''): string
    {
        $setting = self::librarySetting($shop);
        $design = $design && isset(self::available()[$design]) ? $design : $setting['design'];
        try { $color = self::normaliseColor($color ?? $setting['color']); } catch (\Throwable) { $color = null; }
        $colours = self::colours($color ?? self::brandColor($shop));
        $st = self::LIBRARY_STYLES[$design] ?? self::LIBRARY_STYLES['classic'];
        $base = 'font-family:'.$st['font'].';font-size:16px;line-height:25px;color:'.$st['text'].';';
        $body = preg_replace('#<p>\s*</p>#', '', $bodyHtml);
        $body = strtr($body, [
            '<p>' => '<p style="margin:0 0 14px 0;'.$base.'">',
            '<ul>' => '<ul style="margin:0 0 14px 0;padding-left:22px;'.$base.'">',
            '<ol>' => '<ol style="margin:0 0 14px 0;padding-left:22px;'.$base.'">',
            '<li>' => '<li style="margin:0 0 4px 0;'.$base.'">',
            '<strong>' => '<strong style="font-weight:bold;color:'.$st['strong'].';">',
            '<b>' => '<b style="font-weight:bold;color:'.$st['strong'].';">',
        ]);
        $body = str_replace('<a href="', '<a style="color:'.$colours['brand_ink'].';font-weight:bold;text-decoration:underline;" target="_blank" href="', $body);
        // Text outside any paragraph (a body written without <p>) still gets the design's font.
        $body = '<div style="'.$base.'">'.$body.'</div>';
        $shopVars = array_filter(self::shopVars($shop), fn ($v) => $v !== '' && $v !== [] && $v !== 0);
        $vars = array_merge(['shop_name' => '', 'shop_tagline' => '', 'shop_address' => '', 'shop_phones' => [], 'shop_email' => '', 'shop_website' => '',
            'shop_website_url' => '', 'shop_logo_url' => '', 'logo_width' => 0, 'logo_height' => 0, 'show_shop_name_with_logo' => true,
            'opening_hours' => [], 'footer_note' => '', 'review_url' => '', 'unsubscribe_url' => '', 'customer_first_name' => 'there'],
            $shopVars, $colours, ['email_subject' => $subject, 'email_heading' => $subject, 'email_preheader' => '', 'email_badge' => $badge, 'body_html' => $body]);
        $vars['show_shop_name_with_logo'] = (bool) $vars['show_shop_name_with_logo'];
        return view('emails.designs.'.$design.'._library', $vars)->render();
    }

    private static function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
