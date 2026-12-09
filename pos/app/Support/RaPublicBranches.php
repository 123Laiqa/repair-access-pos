<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/**
 * Warehouses (stock-requests feature) are back-office branches: never listed on
 * the public website, booking forms, catalogue branch pickers or shop APIs, and
 * never accepted as a collection or visit branch. They may still dispatch UK
 * delivery orders.
 */
final class RaPublicBranches
{
    private static ?bool $hasFlag = null;

    /** @template T of \Illuminate\Database\Query\Builder @param T $query @return T */
    public static function only($query, string $column = 'is_warehouse')
    {
        self::$hasFlag ??= Schema::hasColumn('ra_branches', 'is_warehouse');
        return self::$hasFlag ? $query->where(fn ($q) => $q->where($column, false)->orWhereNull($column)) : $query;
    }

    public static function forget(): void
    {
        self::$hasFlag = null;
    }
}
