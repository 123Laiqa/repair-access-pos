<?php

namespace App\Services\Phones;

use Illuminate\Support\Facades\DB;

/**
 * The phone trader dashboard in the words and the order of a phone trader's old POS, where the page is "Dashboard" (the owner's list
 * "exact words and order", 31 Dec 2026, page C5). Same switch as OldWords (RA_PHONE_MATCH_SHOPS, off by default): with it off, every word and
 * place on the page is ours, as before.
 *
 * Every old word here was read from the old screen, spelling and capitals as they are there. Nothing is made up: what the list doesn't name
 * keeps our word, and a box only we have stays, after the old ones. Only words and order change. Every number is the one the page worked out
 * before, for the same shop and the same branches; an old box whose number the page doesn't work out is not shown at all.
 */
final class OldDashboard
{
    /** Part of the page => [our word => the old word], in the old order. */
    private const WORDS = [
        // The four cards, and the two lines over the list of top items (the old chart's axes)
        'home' => ['Sales' => 'Sales Over Time', 'Top selling' => 'Top Selling Items', 'How many sold' => 'Quantity', 'Repairs today' => 'Shop Repairs — today', 'Phones by place' => 'IMEI stock pipeline'],
        // The seven boxes of repairs
        'repairs' => ['Booked in' => 'Booked in today', 'Repaired' => 'Repaired today', 'Handed over' => 'Handed over today', 'In progress' => 'In progress', 'Ready to collect' => 'Ready to collect',
            'Payments taken' => 'Payments taken today', 'Refunds paid' => 'Refunds paid today'],
        // The places a phone can be in: in the card, and in the row of boxes under "IMEI ITEMS"
        'places' => ['Unprocessed' => 'Unprocessed', 'Repair' => 'Repair', 'QC' => 'Quality control', 'Stock' => 'Stock'],
        'boxes' => ['Unprocessed' => 'IMEI Unprocessed', 'Repair' => 'IMEI Repair', 'QC' => 'IMEI Quality Control', 'Stock' => 'IMEI Stock'],
    ];

    /** Old words for a thing that has no words of ours on the page: two links, the button at the right of each card's heading, chart words, two headings. */
    public const MORE = [
        'today' => "Today's activity", 'today_title' => 'Activity report for today', 'fold' => 'Collapse / expand', 'amount' => 'Amount', 'sales' => 'Sales', 'item' => 'Item',
        'report' => 'Summary report', 'imei' => 'IMEI ITEMS', 'other' => 'NON IMEI ITEMS',
    ];

    public static function on(?object $u): bool
    {
        return OldWords::for($u);
    }

    /** Our word, or the old one for a shop that is matched to its old POS. */
    public static function say(?object $u, string $ours, string $page = 'home'): string
    {
        return self::on($u) ? self::WORDS[$page][$ours] ?? $ours : $ours;
    }

    /** The old dashboard has the shop's own name over it. */
    public static function title(?object $u, string $ours): string
    {
        return self::on($u) ? ((string) DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('name') ?: $ours) : $ours;
    }

    /** For the QA table and the tests: every old word in use. */
    public static function all(): array
    {
        return ['words' => self::WORDS, 'more' => self::MORE];
    }
}
