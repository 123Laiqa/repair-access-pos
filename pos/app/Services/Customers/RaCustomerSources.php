<?php

namespace App\Services\Customers;

use App\Services\RaCustomerRecords as R;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/** A shop's own list of "how did this customer find you?" answers. The built-in answers can be renamed or hidden, not deleted. */
final class RaCustomerSources
{
    public const MAX_OWN = 20;

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_customer_sources') && RaShopFeatures::allows($shop, 'all-pages');
    }

    private static function rows(int $shop): array
    {
        $memo = request()->attributes;
        if (!$memo->has("ra_customer_sources.$shop")) $memo->set("ra_customer_sources.$shop", Schema::hasTable('ra_customer_sources')
            ? DB::table('ra_customer_sources')->where('ra_shop_id', $shop)->orderBy('id')->get()->keyBy('source_key')->all() : []);
        return $memo->get("ra_customer_sources.$shop");
    }

    public static function forget(int $shop): void
    {
        request()->attributes->remove("ra_customer_sources.$shop");
    }

    /** Every name staff may have used, hidden ones too, so old customers keep a readable source. */
    public static function names(?int $shop = null): array
    {
        $shop ??= (int) (auth()->user()?->ra_shop_id ?? 0);
        $out = R::STAFF_SOURCES;
        // With the switch off, the built-in names come back; a shop's own answers stay readable.
        $on = $shop && self::enabled($shop);
        foreach ($shop ? self::rows($shop) : [] as $key => $r) if ($on || !isset(R::STAFF_SOURCES[$key])) $out[$key] = $r->name;
        return $out;
    }

    /** The answers staff can choose now. */
    public static function choices(?int $shop = null): array
    {
        $shop ??= (int) (auth()->user()?->ra_shop_id ?? 0);
        if (!$shop || !self::enabled($shop)) return R::STAFF_SOURCES;
        $rows = self::rows($shop);
        return array_filter(self::names($shop), fn ($k) => !($rows[$k]->is_hidden ?? false), ARRAY_FILTER_USE_KEY);
    }

    /** @return list<object> for the setup page */
    public static function list(int $shop): array
    {
        $rows = self::rows($shop);
        $used = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNotNull('first_source')->groupBy('first_source')->selectRaw('first_source, COUNT(*) n')->pluck('n', 'first_source');
        return array_map(fn ($k, $n) => (object) ['key' => $k, 'name' => $n, 'hidden' => (bool) ($rows[$k]->is_hidden ?? false), 'own' => !isset(R::STAFF_SOURCES[$k]), 'used' => (int) ($used[$k] ?? 0)],
            array_keys(self::names($shop)), self::names($shop));
    }

    public static function add(int $shop, string $name): void
    {
        DB::transaction(function () use ($shop, $name) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            self::forget($shop);
            self::unique($shop, $name, null);
            $own = DB::table('ra_customer_sources')->where('ra_shop_id', $shop)->where('source_key', 'like', 'own_%')->pluck('source_key')->map(fn ($k) => (int) substr($k, 4));
            if ($own->count() >= self::MAX_OWN) throw ValidationException::withMessages(['name' => 'You can add up to '.self::MAX_OWN.' answers of your own. Rename or hide one instead.']);
            DB::table('ra_customer_sources')->insert(['ra_shop_id' => $shop, 'source_key' => 'own_'.((int) $own->max() + 1), 'name' => $name, 'is_hidden' => false, 'created_at' => now(), 'updated_at' => now()]);
        });
        self::forget($shop);
    }

    public static function save(int $shop, string $key, string $name, bool $hidden): void
    {
        abort_unless(isset(self::names($shop)[$key]), 404);
        self::unique($shop, $name, $key);
        if ($hidden && count(array_diff(array_keys(self::choices($shop)), [$key])) === 0) throw ValidationException::withMessages(['name' => 'Keep at least one answer showing.']);
        DB::table('ra_customer_sources')->upsert([['ra_shop_id' => $shop, 'source_key' => $key, 'name' => $name, 'is_hidden' => $hidden, 'created_at' => now(), 'updated_at' => now()]],
            ['ra_shop_id', 'source_key'], ['name', 'is_hidden', 'updated_at']);
        self::forget($shop);
    }

    private static function unique(int $shop, string $name, ?string $except): void
    {
        foreach (self::names($shop) + R::VERIFIED_SOURCES + ['unknown' => 'Unknown'] as $k => $n)
            if ((string) $k !== $except && mb_strtolower($n) === mb_strtolower($name)) throw ValidationException::withMessages(['name' => "\"$n\" is already on the list."]);
    }
}
