<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Trade website batch 1: POS-controlled storefront sections.
 *
 * Today every storefront shows Repair, Buy, Sell and Accessories because `tabs` is fixed in
 * dedicated-shop.html. This class lets a shop hide a section it does not run, which is the first
 * thing a trade shop needs (a parts supplier has no Sell or Repair section).
 *
 * Nothing changes until RA_TRADE_WEBSITE_ENABLED is on AND the shop has saved a choice:
 * publicSections() returns null while the flag is off, while the table is missing, or when the
 * rows cannot be read, and the storefront then falls back to its own fixed list. That keeps the
 * approved storefront intact on every shop that has not opted in.
 *
 * PARTS is stored but not published yet: the storefront has no parts catalogue until batch 2 of
 * docs/specs/trade-website-gaps-20261216.md. Saving the switch early means batch 2 only has to
 * add the catalogue, not another settings screen.
 */
final class RaWebsiteSections
{
    /** Sections a shop can switch, in storefront order. */
    public const SECTIONS = [
        'repair' => 'Repair',
        'buy' => 'Buy',
        'sell' => 'Sell',
        'accessories' => 'Accessories',
        'parts' => 'Parts',
    ];

    /** Sections today's storefront can actually render. Parts joins this list with batch 2. */
    public const PUBLISHED = ['repair', 'buy', 'sell', 'accessories'];

    public static function installed(): bool
    {
        return Schema::hasTable('ra_website_sections');
    }

    public static function enabled(): bool
    {
        return (bool) config('ra_trade_website.enabled') && self::installed();
    }

    /** Every switch for the POS screen, defaulting to on. */
    public static function states(int $shop): array
    {
        $rows = self::installed()
            ? DB::table('ra_website_sections')->where('ra_shop_id', $shop)->pluck('enabled', 'section')
            : collect();
        $states = [];
        foreach (self::SECTIONS as $key => $name) {
            $states[$key] = [
                'name' => $name,
                'enabled' => $rows->has($key) ? (bool) $rows->get($key) : true,
                'published' => in_array($key, self::PUBLISHED, true),
            ];
        }
        return $states;
    }

    /**
     * Save one switch. At least one publishable section must stay on, otherwise a shop could
     * save a storefront with no sections at all and leave customers with a dead website.
     */
    public static function set(int $shop, string $section, bool $enabled, ?int $by = null): void
    {
        if (!isset(self::SECTIONS[$section])) {
            throw ValidationException::withMessages(['section' => 'Unknown website section.']);
        }
        if (!self::installed()) {
            throw ValidationException::withMessages(['section' => 'Website sections are not available yet.']);
        }
        if (!$enabled && in_array($section, self::PUBLISHED, true)) {
            $remaining = array_filter(
                self::states($shop),
                static fn (array $s, string $key) => $s['published'] && $s['enabled'] && $key !== $section,
                ARRAY_FILTER_USE_BOTH
            );
            if (!$remaining) {
                throw ValidationException::withMessages(['section' => 'Your website must keep at least one section.']);
            }
        }
        DB::table('ra_website_sections')->updateOrInsert(
            ['ra_shop_id' => $shop, 'section' => $section],
            ['enabled' => $enabled, 'updated_by' => $by, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    /**
     * The sections the storefront should show, or null to leave the storefront exactly as it is.
     * Null covers: flag off, table missing, unreadable rows, and a shop that has hidden everything
     * (which cannot be saved through set(), but could exist from a hand-edited row).
     */
    public static function publicSections(int $shop): ?array
    {
        if (!self::enabled()) {
            return null;
        }
        try {
            $rows = DB::table('ra_website_sections')->where('ra_shop_id', $shop)->pluck('enabled', 'section');
        } catch (Throwable) {
            return null;
        }
        if ($rows->isEmpty()) {
            return null;
        }
        $sections = array_values(array_filter(
            self::PUBLISHED,
            static fn (string $key) => !$rows->has($key) || (bool) $rows->get($key)
        ));
        return $sections ?: null;
    }
}
