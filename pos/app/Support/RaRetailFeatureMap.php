<?php
namespace App\Support;

/** Explicit allow-list. Unknown routes are never guessed into a module. */
final class RaRetailFeatureMap
{
    private const PREFIXES = [
        'damaged-stock' => ['/pos/damaged-stock'],
        // Most specific matches first. Prefix matching always checks segment boundaries.
        'retail-returns' => ['/pos/returns', '/pos/refunds', '/pos/return-', '/pos/exchanges'],
        'retail-till' => ['/pos/financial', '/pos/cash', '/pos/finance', '/pos/accounts', '/pos/payment-accounts', '/pos/reports'],
        'retail-procurement' => ['/pos/purchase-orders', '/pos/suppliers', '/pos/goods-received'],
        'retail-buyback' => ['/pos/catalog/buy-intakes', '/pos/buyback'],
        'retail-checkout' => ['/pos/checkout', '/pos/sales', '/pos/invoices', '/pos/price-lists'],
        'retail-repairs' => ['/pos/repairs', '/pos/repair-', '/pos/repair-board', '/pos/technician'],
        'retail-stock' => ['/pos/inventory', '/pos/phones', '/pos/stock-controls', '/pos/stock-', '/pos/stocks'],
        'retail-catalogue' => ['/pos/catalog', '/pos/catalog-manager', '/pos/master-catalogue', '/pos/catalogue', '/pos/categories'],
        'retail-customers' => ['/pos/customers', '/pos/customer-devices'],
        'retail-support' => ['/pos/customer-support', '/support'],
        'retail-trade' => ['/pos/trade'],
        'retail-corporate' => ['/pos/corporate'],
        'retail-wholesale' => ['/pos/wholesale'],
        'retail-website' => ['/pos/website', '/pos/settings/website'],
        'retail-hardware' => ['/pos/hardware'],
        'retail-vat' => ['/pos/tax-settings', '/pos/branch-tax-settings', '/pos/tax-review', '/pos/margin-preflight'],
    ];

    public static function key(string $path): ?string
    {
        $path = '/'.trim($path, '/');
        if ($path === '/pos/catalog') return 'retail-catalogue';
        foreach (self::PREFIXES as $feature => $prefixes) {
            foreach ($prefixes as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix.'/') ||
                    (str_ends_with($prefix, '-') && str_starts_with($path, $prefix))) return $feature;
            }
        }
        return null;
    }
}
