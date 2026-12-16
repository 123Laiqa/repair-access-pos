<?php

namespace App\Services\SupplierCatalogue;

/** Test stand-in with sample parts. Never contacts a supplier. */
class FakeSupplierFeed implements SupplierFeed
{
    public static ?array $rows = null;

    public function rows(int $shop, int $supplier): array
    {
        return self::$rows ?? [
            ['supplier_sku' => 'SAMPLE-IP13-OLED', 'name' => 'Sample iPhone 13 OLED screen', 'cost_pence' => 6500, 'stock_status' => 'in_stock', 'compatible' => 'iPhone 13'],
            ['supplier_sku' => 'SAMPLE-IP13-BATT', 'name' => 'Sample iPhone 13 battery', 'cost_pence' => 1400, 'stock_status' => 'low', 'compatible' => 'iPhone 13'],
            ['supplier_sku' => 'SAMPLE-S22-BACK', 'name' => 'Sample Galaxy S22 back glass', 'cost_pence' => 900, 'stock_status' => 'out', 'compatible' => 'Galaxy S22'],
        ];
    }
}
