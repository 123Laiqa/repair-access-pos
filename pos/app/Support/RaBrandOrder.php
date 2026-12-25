<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** The order brands are shown in (owner, 24-25 Dec 2026): the ones shops sell most first, then every other brand A to Z. */
final class RaBrandOrder
{
    public static function rank(?string $brand): int
    {
        $b = mb_strtolower(trim((string) $brand)); $order = (array) config('ra_brands.order');
        foreach ($order as $i => $k) if ($b === $k || str_starts_with($b, $k.' ')) return $i;
        return count($order);
    }

    /** Same rule inside a query: ->orderByRaw(RaBrandOrder::sql('b.name'))->orderBy('b.name'). The column is always written in code, never typed by a person. */
    public static function sql(string $column): string
    {
        if (!preg_match('/^[a-z_]+(\.[a-z_]+)?$/D', $column)) throw new \InvalidArgumentException('Column name expected.');
        $out = 'CASE'; $order = array_values((array) config('ra_brands.order'));
        foreach ($order as $i => $k) { $k = preg_replace('/[^a-z0-9 ]/', '', $k); $out .= " WHEN LOWER(TRIM($column)) = '$k' OR LOWER(TRIM($column)) LIKE '$k %' THEN $i"; }
        return $out.' ELSE '.count($order).' END';
    }

    /** Sorts names, or rows by the given field. */
    public static function sort(iterable $rows, ?string $field = null): Collection
    {
        $name = fn ($r) => (string) ($field === null ? $r : data_get($r, $field));
        return collect($rows)->sort(fn ($a, $b) => self::rank($name($a)) <=> self::rank($name($b)) ?: strnatcasecmp($name($a), $name($b)))->values();
    }
}
