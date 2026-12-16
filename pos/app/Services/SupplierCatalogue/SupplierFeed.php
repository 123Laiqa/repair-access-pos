<?php

namespace App\Services\SupplierCatalogue;

/** A supplier's live price list. Each row: supplier_sku, name, cost_pence, stock_status, compatible. */
interface SupplierFeed
{
    public function rows(int $shop, int $supplier): array;
}
