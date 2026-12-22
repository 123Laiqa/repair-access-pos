<?php

namespace App\Support;

use App\Models\User;
use App\Services\RaStarterMenus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the Stock In and Stock Out cards on Overview offer, by shop type (owner, 22 Dec 2026).
 * Repair and retail: everyday counter work. Trade: bulk work and trade orders. Both: the everyday actions, then the trade ones.
 * An action whose feature is switched off is left out.
 */
final class RaOverviewStock
{
    /** @return array{in: list<array{label: string, url: string}>, out: list<array{label: string, url: string}>, text: array{in: string, out: string}} */
    public static function actions(User $u, array $states, ?int $branch): array
    {
        $shop = (int) $u->ra_shop_id;
        $mode = Schema::hasColumn('ra_shops', 'business_mode') ? (DB::table('ra_shops')->where('id', $shop)->value('business_mode') ?: 'retail') : 'retail';
        $on = fn (string $f) => $states[$f]['enabled'] ?? false;
        $act = fn (string $label, string $url) => ['label' => $label, 'url' => $url];
        $in = $out = [];
        if ($mode !== 'trade') {
            if ($on('retail-stock')) $in[] = $act('Add parts and accessories', config('ra_pos_tools.stock_wizard') ? route('ra.stock-wizard') : route('ra.inventory'));
            if ($on('retail-buyback')) $in[] = $act('Buy a device from a customer', route('ra.catalog.index', ['tab' => 'intakes', 'branch' => $branch]));
            if ($on('retail-checkout')) $out[] = $act('Start a sale', route('ra.checkout', ['branch' => $branch]));
        }
        if ($mode !== 'retail') {
            if ($on('retail-stock')) $in[] = $act('Bulk add stock', route('ra.stock.bulk-add'));
            if ($on('retail-procurement')) $in[] = $act('Receive purchase orders', route('ra.po.index'));
            if (self::hasTrade($u, $on('retail-trade'))) $out[] = $act('Trade orders', route('ra.starter.section', ['section' => 'trade']));
            if ($on('retail-checkout')) $out[] = $act('Bulk sale', route('ra.checkout', ['branch' => $branch, 'bulk' => 1]));
        }
        return ['in' => $in, 'out' => $out, 'text' => $mode === 'trade'
            ? ['in' => 'Add a whole delivery at once, or receive an order from a supplier.', 'out' => 'See what your trade customers have ordered, or sell from a list.']
            : ['in' => 'Add items to stock, or buy a device from a customer.', 'out' => 'Find an item by name, IMEI or barcode and sell it.']];
    }

    /** The Trade Orders page has something for this person. With Trade off, old job history alone doesn't count. */
    private static function hasTrade(User $u, bool $trade): bool
    {
        if (!RaStarterMenus::available()) return false;
        foreach (RaStarterMenus::section($u, 'trade') as $l) if ($trade || $l['path'] !== '/pos/trade/jobs') return true;
        return false;
    }
}
