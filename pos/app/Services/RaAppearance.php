<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * POS Settings → Appearance. Colours and font for the staff POS only (never the customer website).
 * Product default ← shop default ← the user's own choice. Nothing is injected for users with no choice at
 * either level, so their screens stay exactly as before. All values are validated hex or a whitelisted font key.
 */
final class RaAppearance
{
    /** Editable colours, with the product defaults used by ra.layout today. */
    public const COLOURS = [
        'accent' => ['Buttons and links', '#2583eb'],
        'heading' => ['Headings', '#122c49'],
        'text' => ['Body text', '#213c59'],
        'page' => ['Page background', '#f4f8fd'],
        'sidebar' => ['Menu background', '#ffffff'],
    ];

    /** Named swatches. Each passes the contrast rules below. */
    public const PRESETS = [
        'classic' => ['Repair Access blue', ['accent' => '#2583eb', 'heading' => '#122c49', 'text' => '#213c59', 'page' => '#f4f8fd', 'sidebar' => '#ffffff']],
        'midnight' => ['Midnight', ['accent' => '#3b5bdb', 'heading' => '#14162b', 'text' => '#2b2f45', 'page' => '#f3f4fa', 'sidebar' => '#14162b']],
        'forest' => ['Forest', ['accent' => '#1f7a4d', 'heading' => '#12321f', 'text' => '#25392d', 'page' => '#f2f7f3', 'sidebar' => '#ffffff']],
        'berry' => ['Berry', ['accent' => '#a3245a', 'heading' => '#3a0f22', 'text' => '#3b2530', 'page' => '#fbf3f6', 'sidebar' => '#ffffff']],
        'graphite' => ['Graphite', ['accent' => '#3d4450', 'heading' => '#16191d', 'text' => '#2a2e35', 'page' => '#f3f4f5', 'sidebar' => '#22262c']],
        'sunset' => ['Sunset', ['accent' => '#b54708', 'heading' => '#3b1d06', 'text' => '#3a2a1f', 'page' => '#fdf6ef', 'sidebar' => '#ffffff']],
    ];

    /** Curated, readable fonts. System and common fonts only: nothing is fetched from a third party. */
    public const FONTS = [
        'default' => ['Standard (Inter / system)', 'Inter,system-ui,-apple-system,Segoe UI,Arial,sans-serif'],
        'system' => ['Your device’s font', 'system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif'],
        'verdana' => ['Wide and clear (Verdana)', 'Verdana,Tahoma,Geneva,sans-serif'],
        'arial' => ['Classic (Arial)', 'Arial,Helvetica,sans-serif'],
        'trebuchet' => ['Friendly (Trebuchet)', '"Trebuchet MS",Tahoma,sans-serif'],
        'georgia' => ['Serif (Georgia)', 'Georgia,"Times New Roman",serif'],
    ];

    public const MIN_CONTRAST = 4.5;
    private const WHITE = '#ffffff';

    public static function enabled(): bool
    {
        return (bool) config('ra_appearance.enabled') && Schema::hasTable('ra_shop_appearance');
    }

    /** Any active staff user of an approved shop. Platform (super admin) accounts have no shop look. */
    public static function eligible(?object $u): bool
    {
        return $u && !$u->trashed() && $u->ra_shop_id && $u->ra_status === 'active' && !$u->ra_support_grant_id
            && self::shopInPilot((int) $u->ra_shop_id)
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists();
    }

    /** With a pilot list set, only those shops get Appearance; everyone else is unchanged. */
    public static function shopInPilot(int $shop): bool
    {
        $list = (array) config('ra_appearance.shops', []);
        return $list === [] || in_array($shop, array_map('intval', $list), true);
    }

    public static function canEditShop(object $u): bool
    {
        if (!self::eligible($u)) return false;
        if ($u->ra_role === 'owner') return true;
        return DB::table('ra_appearance_editors')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->exists();
    }

    /** ['colours' => [...] , 'font' => key] or null when nothing is stored. */
    public static function shopLook(int $shop): ?array
    {
        $r = DB::table('ra_shop_appearance')->where('ra_shop_id', $shop)->first();
        return $r ? self::decode($r) : null;
    }

    public static function userLook(object $u): ?array
    {
        $r = DB::table('ra_user_appearance')->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->first();
        return $r ? self::decode($r) : null;
    }

    public static function productLook(): array
    {
        return ['colours' => array_map(fn ($c) => $c[1], self::COLOURS) + ['text_mode' => 'manual'], 'font' => 'default'];
    }

    /** What the user sees: their own look, else the shop default, else the product default. */
    public static function effective(object $u): array
    {
        return self::userLook($u) ?? self::shopLook((int) $u->ra_shop_id) ?? self::productLook();
    }

    /** Validates and normalises input. Returns [look, errors]. */
    public static function normalise(array $in): array
    {
        $errors = [];
        $colours = [];
        foreach (self::COLOURS as $key => [$label, $default]) {
            $v = strtolower(trim((string) ($in['colours'][$key] ?? $default)));
            if (preg_match('/^#([0-9a-f]{3})$/', $v, $m)) $v = '#'.implode('', array_map(fn ($c) => $c.$c, str_split($m[1])));
            if (!preg_match('/^#[0-9a-f]{6}$/', $v)) { $errors["colours.$key"] = "$label must be a colour like #1A2B3C."; continue; }
            $colours[$key] = $v;
        }
        $mode = ($in['text_mode'] ?? 'auto') === 'manual' ? 'manual' : 'auto';
        $font = array_key_exists((string) ($in['font'] ?? ''), self::FONTS) ? (string) $in['font'] : null;
        if ($font === null) $errors['font'] = 'Choose a font from the list.';
        if ($errors) return [null, $errors];
        if ($mode === 'auto') {
            $colours['text'] = self::autoText($colours['page']);
            if (self::contrast($colours['heading'], self::WHITE) < self::MIN_CONTRAST || self::contrast($colours['heading'], $colours['page']) < self::MIN_CONTRAST) {
                $colours['heading'] = self::readableOn($colours['heading'], [$colours['page'], self::WHITE]);
            }
        }
        $colours['text_mode'] = $mode;
        $look = ['colours' => $colours, 'font' => $font];
        return [$look, self::contrastErrors($look)];
    }

    /** Text and headings must read on the page and on white cards (WCAG AA, 4.5:1). Menu text is always automatic. */
    public static function contrastErrors(array $look): array
    {
        $c = $look['colours'];
        $e = [];
        foreach (['text' => 'Body text', 'heading' => 'Headings'] as $k => $label) {
            foreach (['page' => 'the page background', 'card' => 'white cards'] as $bgKey => $bgLabel) {
                $bg = $bgKey === 'card' ? self::WHITE : $c['page'];
                $r = self::contrast($c[$k], $bg);
                if ($r < self::MIN_CONTRAST) $e["colours.$k"] = sprintf('%s is hard to read on %s (contrast %.1f:1, needs %.1f:1). Pick a darker text colour or a lighter background.', $label, $bgLabel, $r, self::MIN_CONTRAST);
            }
        }
        return $e;
    }

    /** CSS to inject for a look, or '' when it is the product default (screens stay exactly as today). */
    public static function css(array $look): string
    {
        $c = $look['colours'];
        $font = self::FONTS[$look['font']][1] ?? self::FONTS['default'][1];
        $p = self::productLook();
        if (array_intersect_key($c, self::COLOURS) == array_intersect_key($p['colours'], self::COLOURS) && $look['font'] === 'default') return '';
        $accent = $c['accent'];
        $onAccent = self::autoText($accent);
        $link = self::readableOn($accent, [self::WHITE, self::mix($accent, self::WHITE, .88)]);
        $sky = self::mix($accent, self::WHITE, .9);
        $sky2 = self::mix($accent, self::WHITE, .96);
        $hover = self::shade($accent, -.12);
        $muted = self::readableOn(self::mix($c['text'], $c['page'], .35), [self::WHITE, $c['page']]);
        $side = $c['sidebar'];
        $sideText = self::autoText($side) === self::WHITE ? '#e6ebf2' : self::readableOn('#55697f', [$side]);
        $sideActiveBg = self::luminance($side) < .3 ? self::mix($accent, $side, .55) : self::mix($accent, self::WHITE, .9);
        $sideActive = self::readableOn(self::luminance($side) < .3 ? self::WHITE : $accent, [$sideActiveBg]);
        $sideLabel = self::luminance($side) < .3 ? '#a9b6c7' : '#7d8ea3';
        $vars = "--brand:$link;--dark:{$c['heading']};--ink:{$c['text']};--muted:$muted;--sky:$sky;--sky2:$sky2";
        return ":root{{$vars}}"
            ."body{background:{$c['page']};font-family:$font}"
            .".btn,button.btn{background:$accent;border-color:$accent;color:$onAccent}.btn:hover{background:$hover}"
            .".btn.soft,button.soft{background:$sky;border-color:".self::mix($accent, self::WHITE, .8).";color:$link}"
            .".brand-mark{background:$accent;color:$onAccent;box-shadow:none}.avatar{background:$sky;color:$link}"
            .".pill{background:$sky;color:$link}details.details summary{color:$link}"
            .".sidebar{background:$side}.sidebar .brand{color:".(self::autoText($side) === self::WHITE ? self::WHITE : $c['heading'])."}"
            .".nav-label{color:$sideLabel}.nav-link,.ra-nav-group>summary{color:$sideText}"
            .".nav-link:hover,.nav-link.active,.ra-nav-group[open]>summary{background:$sideActiveBg;color:$sideActive}"
            .".nav-bottom{background:".(self::luminance($side) < .3 ? self::mix($side, self::WHITE, .1).';border-color:'.self::mix($side, self::WHITE, .2) : 'var(--sky2)').";color:$sideText}"
            .".nav-bottom b{color:".(self::luminance($side) < .3 ? self::WHITE : 'var(--dark)')."}"
            .(self::luminance($side) < .3 ? ".nav-bottom p{color:$sideText}" : '');
    }

    /** Suggested palette from the shop's existing logo (Website settings). Null when there is no readable logo. */
    public static function fromLogo(int $shop): ?array
    {
        $path = (string) DB::table('ra_shops')->where('id', $shop)->value('logo_path');
        if ($path === '' || !preg_match('#^'.$shop.'/logo-[a-z0-9]{16}\.(png|jpg|webp)$#', $path) || !function_exists('imagecreatefromstring')) return null;
        $file = 'website-media/'.$path;
        if (!Storage::disk('local')->exists($file)) return null;
        $img = @imagecreatefromstring((string) Storage::disk('local')->get($file));
        if (!$img) return null;
        return self::paletteFromImage($img);
    }

    /** Most common saturated colour becomes the accent; the rest is derived so contrast rules pass. */
    public static function paletteFromImage(\GdImage $img): ?array
    {
        $small = imagecreatetruecolor(48, 48);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $img, 0, 0, 0, 0, 48, 48, imagesx($img), imagesy($img));
        $buckets = [];
        for ($x = 0; $x < 48; $x++) for ($y = 0; $y < 48; $y++) {
            $rgba = imagecolorat($small, $x, $y);
            if ((($rgba >> 24) & 0x7f) > 60) continue; // mostly transparent
            $r = ($rgba >> 16) & 0xff; $g = ($rgba >> 8) & 0xff; $b = $rgba & 0xff;
            $max = max($r, $g, $b); $min = min($r, $g, $b);
            if ($max - $min < 40 || $max < 40 || $min > 225) continue; // grey, black or white
            $key = sprintf('%02x%02x%02x', intdiv($r, 24) * 24 + 12, intdiv($g, 24) * 24 + 12, intdiv($b, 24) * 24 + 12);
            $buckets[$key] = ($buckets[$key] ?? 0) + 1;
        }
        if (!$buckets) return null;
        arsort($buckets);
        $accent = '#'.array_key_first($buckets);
        $accent = self::readableOn($accent, [self::WHITE], 3.0); // buttons and large text stay legible
        $heading = self::readableOn(self::shade($accent, -.62), [self::WHITE, self::mix($accent, self::WHITE, .95)]);
        $page = self::mix($accent, self::WHITE, .95);
        [$look] = self::normalise(['colours' => ['accent' => $accent, 'heading' => $heading, 'page' => $page, 'sidebar' => self::WHITE], 'text_mode' => 'auto', 'font' => 'default']);
        return $look;
    }

    public static function save(string $table, array $where, array $look, int $actor, array $extra = []): void
    {
        DB::table($table)->updateOrInsert($where, $extra + ['colours' => json_encode($look['colours']), 'font' => $look['font'],
            'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
    }

    // ---- colour maths ----

    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function ($v) {
            $v /= 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));
        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a); $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** Black-ish or white, whichever reads better on the background. */
    public static function autoText(string $bg): string
    {
        $dark = '#1b2430';
        return self::contrast(self::WHITE, $bg) >= self::contrast($dark, $bg) ? self::WHITE : $dark;
    }

    /** Darkens (or lightens on dark backgrounds) until the colour reads on every background given. */
    public static function readableOn(string $hex, array $bgs, float $min = self::MIN_CONTRAST): string
    {
        $dir = array_sum(array_map(fn ($b) => self::luminance($b), $bgs)) / count($bgs) > .4 ? -1 : 1;
        for ($i = 0; $i < 40; $i++) {
            $ok = true;
            foreach ($bgs as $b) if (self::contrast($hex, $b) < $min) { $ok = false; break; }
            if ($ok) return $hex;
            $hex = self::shade($hex, $dir * .06);
        }
        return $dir < 0 ? '#000000' : self::WHITE;
    }

    /** Mix a with b; $t is the share of b (0..1). */
    public static function mix(string $a, string $b, float $t): string
    {
        $x = self::rgb($a); $y = self::rgb($b);
        return self::hex(array_map(fn ($i) => $x[$i] + ($y[$i] - $x[$i]) * $t, [0, 1, 2]));
    }

    /** Negative darkens towards black, positive lightens towards white. */
    public static function shade(string $hex, float $t): string
    {
        return $t < 0 ? self::mix($hex, '#000000', -$t) : self::mix($hex, self::WHITE, $t);
    }

    private static function rgb(string $hex): array
    {
        $h = ltrim($hex, '#');
        return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }

    private static function hex(array $rgb): string
    {
        return '#'.implode('', array_map(fn ($v) => sprintf('%02x', max(0, min(255, (int) round($v)))), $rgb));
    }

    private static function decode(object $r): array
    {
        $c = json_decode((string) $r->colours, true) ?: [];
        $p = self::productLook();
        $c = array_filter(array_intersect_key($c, self::COLOURS), fn ($v) => is_string($v) && preg_match('/^#[0-9a-f]{6}$/', $v));
        return ['colours' => array_merge($p['colours'], $c, ['text_mode' => ((json_decode((string) $r->colours, true)['text_mode'] ?? '') === 'auto') ? 'auto' : 'manual']),
            'font' => array_key_exists((string) $r->font, self::FONTS) ? (string) $r->font : 'default'];
    }

    /** CSS for the signed-in user's screens: '' unless the feature is on and a non-default look applies. */
    public static function cssFor(?object $u): string
    {
        if (!self::enabled() || !self::eligible($u)) return '';
        return self::css(self::effective($u));
    }
}
