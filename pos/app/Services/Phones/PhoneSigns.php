<?php

namespace App\Services\Phones;

use App\Services\AgentPro\EvaVoice;
use Illuminate\Support\Facades\Route;

/** One line on the stock and price pages of a phone trader: is this the place for phones, or for other stock? Words and a link only. */
final class PhoneSigns
{
    /** [pages, the place, what it is for, the link to the other kind, its page]. The Prices page is written with its tab. */
    private const SIGNS = [
        [['ra.phones', 'ra.phones.tree', 'ra.phones.items', 'ra.phones.add', 'ra.phones.move', 'ra.phones.moves', 'ra.phones.checks'], 'Phones by IMEI', 'Every phone is one line with its own IMEI. Parts and accessories are not here.', 'Other stock is in Inventory', 'ra.inventory'],
        [['ra.inventory', 'ra.inventory.grid', 'ra.stock.bulk-add', 'ra.stock-files.index', 'ra.stock-wizard', 'ra.stock.index', 'ra.stock-tools.adjust', 'ra.stocktake.index', 'ra.damaged-stock.index', 'ra.buying.low'], 'Other stock', 'Use this for parts, accessories and anything counted by number. A phone may show here as a count, but add, move and check phones by their IMEI.', 'Phones by IMEI', 'ra.phones'],
        [['ra.phones.rates'], 'Phone prices', 'The price of the phones you have in stock. The till, bulk sale, price list and trade website use it first.', 'Parts and accessories are in Other prices', 'ra.price-grid'],
        [['ra.price-grid', 'ra.prices:accessories', 'ra.price-lists.index', 'ra.price-lists.trade', 'ra.products', 'ra.products.bulk'], 'Other prices', 'Use this for parts, accessories and other items. A phone in stock can have a price of its own, and that is used first.', 'Phone prices', 'ra.phones.rates'],
        [['ra.prices:buy', 'ra.grid.devices'], 'Price grid', 'One price for each model, size and grade. A phone in stock can have a price of its own, and that is used first.', 'Phone prices', 'ra.phones.rates'],
    ];

    /** @return array{0:string,1:string,2:string,3:string}|null place, words, link words, link */
    public static function for(?object $u, ?string $route): ?array
    {
        if (!$route || !EvaVoice::named((string) config('ra_phone_layout.signs'), (int) ($u->ra_shop_id ?? 0)) || !PhoneMenu::on($u)) return null;
        if ($route === 'ra.prices') $route .= ':'.request()->route('tab');
        foreach (self::SIGNS as [$routes, $place, $words, $other, $to]) if (in_array($route, $routes, true)) {
            $open = Route::has($to) && ($to !== 'ra.phones.rates' || PhoneRules::may($u, 'prices'));
            return [$place, $words, $open ? $other : '', $open ? route($to) : ''];
        }
        return null;
    }
}
