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

    /**
     * A new name everywhere it is used now: the phones, their product, what is offered on forms, and the lowest number and trade price set for them.
     * Sales, invoices and histories keep the words they were made with. Refused when phones with the new name are already there. Returns how many kinds changed.
     */
    public static function rename(int $shop, int $user, string $of, string $from, string $make, string $to): int
    {
        $from = PhoneTrade::clean($from, 80); $make = $of === 'model' ? PhoneTrade::clean($make, 80) : ''; $to = PhoneTrade::clean($to, $of === 'place' ? 60 : 80);
        if ($to === '') PhoneTrade::no('Type the new name.', 'to');
        if ($to === $from) PhoneTrade::no('That is the same name.', 'to');
        $low = fn ($s) => mb_strtolower(trim((string) $s));
        return DB::transaction(function () use ($shop, $user, $of, $from, $make, $to, $low) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $own = self::list($shop, $of);
            $is = fn (string $name) => $own->first(fn ($x) => $low($x->name) === $low($name) && $low($x->make) === $low($make));
            $mine = $is($from); $there = $is($to); $n = 0;
            if ($of === 'place') {
                if (!$mine) PhoneTrade::no('Only a place you added can be renamed.', 'to');
                if (in_array($low($to), array_map($low, array_merge(PhoneMoves::PLACES, ['Sold', 'Supplier', 'Customer'])), true) || ($there && $there->id !== $mine->id)) PhoneTrade::no("$to is already a place. Choose another name.", 'to');
                DB::table('ra_unit_details')->where('ra_shop_id', $shop)->where('spot', $mine->name)->update(['spot' => $to, 'updated_at' => now()]);
            } else {
                $rows = DB::table('ra_phone_products as k')->join('ra_products as p', 'p.id', '=', 'k.ra_product_id')->where('k.ra_shop_id', $shop)->lockForUpdate()->get(['k.*', 'p.name'])->filter(fn ($k) => $low($k->$of) === $low($from) && ($of !== 'model' || $low($k->make) === $low($make)));
                if ($rows->isEmpty() && !$mine) PhoneTrade::no("$from was not found. Reload the page.", 'to');
                foreach ($rows as $k) {
                    $old = array_map('strval', array_intersect_key((array) $k, array_flip(['type', 'make', 'model', 'capacity', 'specs', 'grade', 'colour'])));
                    $new = [$of => $to] + $old;
                    $key = PhoneStock::key($new);
                    if (DB::table('ra_phone_products')->where('ra_shop_id', $shop)->where('name_key', $key)->where('ra_product_id', '<>', $k->ra_product_id)->exists()) PhoneTrade::no('You already have '.PhoneStock::name($new).". Two kinds of phone can't become one, because each has its own sales. Nothing was changed.", 'to');
                    DB::table('ra_phone_products')->where('ra_product_id', $k->ra_product_id)->update([$of => $to, 'name_key' => $key, 'updated_at' => now()]);
                    // A product the shop named itself, or one from the Prices page, keeps its own name and details.
                    if ($k->name === PhoneStock::name($old)) {
                        DB::table('ra_products')->where('id', $k->ra_product_id)->update(['name' => PhoneStock::name($new), 'updated_at' => now()]);
                        if ($c = ['make' => 'brand', 'grade' => 'condition'][$of] ?? null) DB::table('ra_catalog_product_details')->where('product_id', $k->ra_product_id)->update([$c => $to, 'updated_at' => now()]);
                    }
                    PhoneLevels::rename($shop, $old, $new);
                    $n++;
                }
                if ($of === 'make') foreach (self::list($shop, 'model') as $x) if ($low($x->make) === $low($from)) {
                    if (DB::table('ra_phone_names')->where('ra_shop_id', $shop)->where('of', 'model')->where('make', $to)->where('name', $x->name)->where('id', '<>', $x->id)->exists()) DB::table('ra_phone_names')->where('id', $x->id)->delete();
                    else DB::table('ra_phone_names')->where('id', $x->id)->update(['make' => $to, 'updated_at' => now()]);
                }
            }
            if ($mine && $there && $there->id !== $mine->id) DB::table('ra_phone_names')->where('id', $mine->id)->delete();
            elseif ($mine) DB::table('ra_phone_names')->where('id', $mine->id)->update(['name' => $to, 'updated_at' => now()]);
            PhoneTrade::audit($shop, $user, 'phones.name_changed', ['of' => $of, 'from' => $from, 'to' => $to, 'make' => $make, 'kinds' => $n]);
            return $n;
        }, 3);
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
