<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Several traders per retail shop, with Super Admin category exclusivity (brief 14 Dec, 03:39).
 *
 * Super Admin may make a category (parts, accessories, devices) exclusive to one trader for one shop, but only a category
 * that trader actually supplies to that shop: no trader can hide categories it does not supply. Where exactly one trader
 * holds a category for a shop, other traders' products in that category are not offered to that shop. Where two or more
 * traders claim the same category, nothing is hidden and the overlap is flagged for Super Admin: no priority is invented.
 */
final class RaTradeCategoryAccess
{
    public static function available(): bool
    {
        return Schema::hasColumn('ra_trade_shop_links', 'exclusive_lines');
    }

    /** The categories this link holds exclusively: what Super Admin set, limited to what the trader currently supplies. */
    public static function exclusive(object $link): array
    {
        if (!isset($link->exclusive_lines) || !$link->exclusive_lines) return [];
        $set = array_values(array_intersect((array) json_decode($link->exclusive_lines, true), array_keys(RaTradeBuying::OFFERS)));
        return array_values(array_intersect($set, RaTradeBuying::offered($link)));
    }

    /** line => trader shop ids claiming it, for one shop. */
    public static function claims(int $shop): array
    {
        if (!self::available()) return [];
        $out = [];
        foreach (DB::table('ra_trade_shop_links')->where('ra_shop_id', $shop)->whereNotNull('exclusive_lines')->get() as $l) {
            foreach (self::exclusive($l) as $line) $out[$line][] = (int) $l->trader_shop_id;
        }
        return $out;
    }

    /** Categories this link may not offer because another trader alone holds them for the shop. */
    public static function blockedFor(object $link): array
    {
        $blocked = [];
        foreach (self::claims((int) $link->ra_shop_id) as $line => $traders) {
            if (count($traders) === 1 && $traders[0] !== (int) $link->trader_shop_id) $blocked[] = $line;
        }
        return $blocked;
    }

    /** line => trader ids where two or more traders claim the same category for the shop (not enforced; for review). */
    public static function conflicts(int $shop): array
    {
        return array_filter(self::claims($shop), fn ($t) => count($t) > 1);
    }

    /** Super Admin only. @return array the shop's overlapping claims after the change */
    public function set(int $admin, int $linkId, array $lines): array
    {
        abort_unless(self::available(), 404);
        $lines = array_values(array_unique(array_filter($lines, fn ($l) => is_string($l))));
        if (array_diff($lines, array_keys(RaTradeBuying::OFFERS))) throw ValidationException::withMessages(['lines' => 'Choose parts, accessories or devices.']);
        return DB::transaction(function () use ($admin, $linkId, $lines) {
            $link = DB::table('ra_trade_shop_links')->where('id', $linkId)->lockForUpdate()->first();
            abort_unless($link, 404);
            $outside = array_diff($lines, RaTradeBuying::offered($link));
            if ($outside) {
                throw ValidationException::withMessages(['lines' => 'A trader can only be made exclusive for categories it supplies to this shop. Not supplied: '
                    .implode(', ', array_map(fn ($l) => RaTradeLines::NAMES[$l], $outside)).'.']);
            }
            $before = self::exclusive($link);
            DB::table('ra_trade_shop_links')->where('id', $linkId)->update(['exclusive_lines' => $lines ? json_encode($lines) : null,
                'exclusive_set_by' => $admin, 'exclusive_set_at' => now(), 'updated_at' => now()]);
            $conflicts = self::conflicts((int) $link->ra_shop_id);
            $details = ['link_id' => $linkId, 'before' => $before, 'after' => $lines, 'overlaps' => array_keys($conflicts)];
            foreach ([(int) $link->ra_shop_id, (int) $link->trader_shop_id] as $shop) {
                DB::table('ra_audit_logs')->insert(['actor_id' => $admin, 'ra_shop_id' => $shop, 'action' => 'trade_link.exclusivity_changed',
                    'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
            }
            return $conflicts;
        });
    }
}
