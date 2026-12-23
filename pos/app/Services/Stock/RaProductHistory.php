<?php

namespace App\Services\Stock;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Who changed what on a product. Products are saved from many screens (forms, price grids, imports), so this looks at the
 * rows just before any product update and compares them once the request has finished. Nothing is kept for shops without the switch.
 */
final class RaProductHistory
{
    public const FIELDS = ['name' => 'Name', 'sku' => 'SKU', 'barcode' => 'Barcode', 'category' => 'Category', 'price_pence' => 'Retail price', 'website_price_pence' => 'Website price', 'trade_price_pence' => 'Trade price', 'app_price_pence' => 'App price',
        'cost_pence' => 'Cost price', 'vat_bps' => 'VAT rate', 'serialized' => 'Tracked by IMEI', 'is_active' => 'Available for sale', 'publish_website' => 'On the website', 'product_line' => 'Sold as'];

    /** @var array<int, object> the rows as they were before this request changed them */
    private array $before = [];
    private ?bool $skip = null;

    public static function listen(Application $app): void
    {
        $me = new self;
        DB::beforeExecuting(function (string $sql, array $bindings) use ($me) {
            if (!preg_match('/^update [`"]ra_products[`"] set .*? where (.+)$/is', $sql, $m)) return;
            try { $me->remember($m[1], $bindings); } catch (\Throwable $e) { report($e); }
        });
        $app->terminating(function () use ($me) {
            try { $me->save(); } catch (\Throwable $e) { report($e); }
        });
    }

    private function remember(string $where, array $bindings): void
    {
        $shop = (int) (Auth::user()?->ra_shop_id ?? 0);
        if ($shop && ($this->skip ??= !RaStockTools::enabled($shop))) return;
        $n = substr_count($where, '?');
        foreach (DB::select('select * from ra_products where '.$where, $n ? array_slice(array_values($bindings), -$n) : []) as $p) $this->before[$p->id] ??= (object) array_intersect_key((array) $p, self::FIELDS + ['ra_shop_id' => 1]);
    }

    private function save(): void
    {
        [$was, $this->before, $this->skip] = [$this->before, [], null];
        if (!$was) return;
        $on = $rows = [];
        $user = Auth::user();
        foreach (array_chunk(array_keys($was), 500) as $ids) {
            foreach (DB::table('ra_products')->whereIn('id', $ids)->get() as $now) {
                $old = $was[$now->id]; $shop = (int) $now->ra_shop_id;
                if (!($on[$shop] ??= RaStockTools::enabled($shop))) continue;
                $diff = [];
                foreach (self::FIELDS as $f => $x) if (property_exists($now, $f) && (string) ($old->$f ?? '') !== (string) ($now->$f ?? '')) $diff[$f] = [$old->$f ?? null, $now->$f];
                if ($diff) $rows[] = ['ra_shop_id' => $shop, 'ra_product_id' => $now->id, 'user_id' => $user?->id, 'changes' => json_encode($diff), 'created_at' => now()];
            }
        }
        foreach (array_chunk($rows, 200) as $c) DB::table('ra_product_changes')->insert($c);
    }

    /** A value in words. */
    public static function say(string $field, mixed $v): string
    {
        if ($v === null || $v === '') return $field === 'product_line' ? 'Work it out' : 'Blank';
        if (str_ends_with($field, '_pence')) return '£'.number_format($v / 100, 2);
        if ($field === 'vat_bps') return ($v / 100).'%';
        if (in_array($field, ['serialized', 'is_active', 'publish_website'], true)) return $v ? 'Yes' : 'No';
        return $field === 'product_line' ? ucfirst((string) $v) : (string) $v;
    }
}
