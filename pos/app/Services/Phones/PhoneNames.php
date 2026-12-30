<?php

namespace App\Services\Phones;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Makes, models, grades and places a shop writes down for itself. Names also come from the phones it adds; this list adds to those and can
 * switch one off, so it is no longer offered. A phone that already has the name keeps it.
 */
final class PhoneNames
{
    public const OF = ['make' => 'Make', 'model' => 'Model', 'grade' => 'Grade', 'place' => 'Place'];

    /** 2026_12_31_160000 has run. */
    public static function on(): bool
    {
        return Schema::hasTable('ra_phone_names');
    }

    public static function list(int $shop, string $of): Collection
    {
        return self::on() ? DB::table('ra_phone_names')->where('ra_shop_id', $shop)->where('of', $of)->orderBy('name')->get() : collect();
    }

    /** What to offer on a form: the names in use and the shop's own, without the ones switched off. */
    public static function offer(int $shop, string $of, iterable $used): Collection
    {
        $own = self::list($shop, $of);
        $off = $own->where('off', 1)->map(fn ($x) => mb_strtolower($x->name))->flip();
        return collect($used)->merge($own->pluck('name'))->unique(fn ($v) => mb_strtolower((string) $v))->reject(fn ($v) => isset($off[mb_strtolower((string) $v)]))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** @return array<string, string> "own-12" => name, the places a phone can go to besides the usual ones */
    public static function places(int $shop): array
    {
        return self::list($shop, 'place')->where('off', 0)->mapWithKeys(fn ($p) => ["own-$p->id" => $p->name])->all();
    }

    public static function place(int $shop, string $to): ?object
    {
        return preg_match('/^own-(\d+)$/D', $to, $m) && self::on() ? DB::table('ra_phone_names')->where('ra_shop_id', $shop)->where('of', 'place')->where('off', false)->where('id', (int) $m[1])->first() : null;
    }

    public static function add(int $shop, int $user, string $of, string $name, string $make, bool $sells): void
    {
        $name = PhoneTrade::clean($name, 60);
        $make = $of === 'model' ? PhoneTrade::clean($make, 60) : '';
        if ($name === '') PhoneTrade::no('Type the name.', 'name');
        if ($of === 'model' && $make === '') PhoneTrade::no('Type the make too, such as Apple.', 'make');
        if ($of === 'place' && in_array(mb_strtolower($name), array_map('mb_strtolower', array_merge(PhoneMoves::PLACES, ['Sold', 'Supplier', 'Customer'])), true)) PhoneTrade::no('That place is already there. Choose another name.', 'name');
        $same = self::list($shop, $of)->first(fn ($x) => mb_strtolower($x->name) === mb_strtolower($name) && mb_strtolower($x->make) === mb_strtolower($make));
        if ($same && !$same->off) PhoneTrade::no("$name is already on your list.", 'name');
        if ($same) DB::table('ra_phone_names')->where('id', $same->id)->update(['off' => false, 'updated_at' => now()]);
        else DB::table('ra_phone_names')->insertOrIgnore(['ra_shop_id' => $shop, 'of' => $of, 'make' => $make, 'name' => $name, 'sells' => $of !== 'place' || $sells, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
        PhoneTrade::audit($shop, $user, 'phones.name_added', ['of' => $of, 'name' => $name]);
    }

    /** Offered on forms or not. A place with phones in it stays until they are moved. */
    public static function switch(int $shop, int $user, string $of, string $name, string $make, bool $off): void
    {
        $name = PhoneTrade::clean($name, 80); $make = $of === 'model' ? PhoneTrade::clean($make, 80) : '';
        if ($of === 'place' && $off && ($n = DB::table('ra_unit_details as i')->join('ra_serial_units as u', 'u.id', '=', 'i.ra_serial_unit_id')->where('u.ra_shop_id', $shop)->where('i.spot', $name)->whereIn('u.status', ['in_stock', 'held'])->count())) PhoneTrade::no($n.($n === 1 ? ' phone is' : ' phones are')." in $name. Move ".($n === 1 ? 'it' : 'them').' first.', 'name');
        DB::table('ra_phone_names')->updateOrInsert(['ra_shop_id' => $shop, 'of' => $of, 'make' => $make, 'name' => $name], ['off' => $off, 'updated_at' => now()]);
        PhoneTrade::audit($shop, $user, $off ? 'phones.name_off' : 'phones.name_on', ['of' => $of, 'name' => $name]);
    }
}
