<?php

namespace App\Services\TradeSite;

use App\Services\Phones\{Invoices, PhoneSale, PhoneTrade};
use App\Services\{RaWebsiteLive, RaWebsiteSettings};
use App\Support\{RaDedicatedStorefront, RaFrontendSites, RaStaffPortalOrigin};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

/**
 * A shop's trade website. The website may belong to one shop record and the phones to another (the same business, joined by Repair Access):
 * web_shop_id owns the address, stock_shop_id owns the stock, the sign-ups and the orders.
 */
final class TradeSite
{
    public const SHIPS = ['collect' => 'Collect from the store', 'std' => 'Royal Mail standard', 'exp' => 'Royal Mail express', 'now' => 'Urgent courier'];
    public const PAYS = ['account' => 'On account', 'bank' => 'Bank transfer', 'card' => 'Card'];
    /** Nothing is connected for these yet, so they can't be switched on. */
    public const NOT_YET = ['now', 'card'];
    public const COLOURS = ['teal' => ['Teal', '#0b7b7f', '#062a2e', '#e0f4f3', '#3fd0cd'], 'navy' => ['Navy', '#1f5596', '#0f2140', '#e4edf8', '#8fc0f5'], 'black' => ['Black', '#46565a', '#111617', '#e9eded', '#c9d6d8']];
    public const VAT = ['margin' => 'VAT margin', 'included' => 'VAT included', 'none' => ''];
    private const DEFAULTS = ['name' => '', 'logo' => 'both', 'logo_file' => null, 'colour' => 'teal', 'strap' => 'Phones and tablets for shops that sell them.', 'phone' => '', 'email' => '', 'hours' => '', 'address' => '', 'company' => '', 'terms' => '', 'privacy' => '',
        'vat' => 'none', 'ship' => ['collect' => 1, 'std' => 1, 'exp' => 1, 'now' => 0], 'cost' => ['std' => 600, 'exp' => 1080], 'pays' => ['account' => 1, 'bank' => 1, 'card' => 0]];

    public static function on(): bool
    {
        return (bool) config('ra_trade_site.enabled') && Schema::hasTable('ra_trade_sites');
    }

    public static function forWeb(int $shop): ?object
    {
        return self::on() ? self::ready(DB::table('ra_trade_sites')->where('web_shop_id', $shop)->first()) : null;
    }

    public static function forStock(?int $shop): ?object
    {
        return $shop && self::on() ? self::ready(DB::table('ra_trade_sites')->where('stock_shop_id', $shop)->first()) : null;
    }

    private static function ready(?object $s): ?object
    {
        if (!$s || !PhoneTrade::shop((int) $s->stock_shop_id)) return null;
        $s->set = array_replace_recursive(self::DEFAULTS, json_decode($s->settings, true) ?: []);
        foreach (self::NOT_YET as $k) { if (isset($s->set['ship'][$k])) $s->set['ship'][$k] = 0; if (isset($s->set['pays'][$k])) $s->set['pays'][$k] = 0; }
        return $s;
    }

    /** The trade website this address shows: always on the test address, on the main one only after the owner went live. */
    public static function here(): ?object
    {
        $f = RaStaffPortalOrigin::site();
        if (!$f || !($s = self::forWeb((int) $f->ra_shop_id))) return null;
        return self::test() ? $s : ($s->live_design && strtolower((string) $s->live_host) === strtolower((string) $f->host) ? $s : null);
    }

    public static function test(): bool
    {
        return RaDedicatedStorefront::testAddress();
    }

    /** Asked before anything is known about the visitor, on every request a shop address gets. */
    public static function serves(string $path): bool
    {
        return ($path === 'trade' || str_starts_with($path, 'trade/')) && $path !== 'trade/workshop/apply' && self::here() !== null;
    }

    /** The owner of the business: of the shop with the website, or of the shop with the stock. */
    public static function owns(object $site, ?object $u): bool
    {
        return $u && $u->ra_status === 'active' && $u->ra_role === 'owner' && in_array((int) $u->ra_shop_id, [(int) $site->web_shop_id, (int) $site->stock_shop_id], true);
    }

    public static function save(object $site, array $set): void
    {
        DB::table('ra_trade_sites')->where('id', $site->id)->update(['settings' => json_encode($set), 'updated_at' => now()]);
        $site->set = $set;
    }

    // ---------------------------------------------------------------- the owner's settings

    /** One change from the settings page. */
    public static function change(object $site, int $user, string $what, string $value): void
    {
        $set = $site->set;
        $bad = fn (string $t) => PhoneTrade::no($t, 'value');
        [$a, $b] = array_pad(explode('.', $what, 2), 2, '');
        if ($what === 'logo') $set['logo'] = $value === 'mark' ? 'mark' : 'both';
        elseif ($what === 'colour') $set['colour'] = isset(self::COLOURS[$value]) ? $value : $bad('Choose a colour.');
        elseif ($what === 'vat') $set['vat'] = isset(self::VAT[$value]) ? $value : $bad('Choose what to say about VAT.');
        elseif (in_array($what, ['strap', 'phone', 'hours', 'address', 'company'], true)) $set[$what] = PhoneTrade::clean($value, $what === 'phone' ? 40 : 200);
        elseif ($what === 'email') { $value = trim($value); if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) $bad('Type a full email address.'); $set['email'] = mb_substr($value, 0, 190); }
        elseif (in_array($what, ['terms', 'privacy'], true)) {
            $value = trim($value);
            if ($value !== '' && (!filter_var($value, FILTER_VALIDATE_URL) || !str_starts_with($value, 'https://'))) $bad('Paste the full web address, starting with https://');
            $set[$what] = mb_substr($value, 0, 300);
        } elseif (in_array($a, ['ship', 'pays'], true) && isset($set[$a][$b])) {
            if ($value === '1' && in_array($b, self::NOT_YET, true)) $bad($b === 'card' ? 'Card payments are not switched on for this website yet.' : 'No courier account is connected yet.');
            $set[$a][$b] = $value === '1' ? 1 : 0;
            if (!array_filter($set[$a])) $bad('Keep at least one switched on.');
        } elseif ($a === 'cost' && isset($set['cost'][$b])) {
            $p = PhoneTrade::pence($value, 'the price', 'value') ?? $bad('Type a price.');
            if ($p > 20000) $bad('A delivery price can be up to £200.');
            $set['cost'][$b] = $p;
        } else abort(404);
        self::save($site, $set);
        PhoneTrade::audit((int) $site->stock_shop_id, $user, 'trade_site.setting', ['setting' => $what]);
    }

    public static function price(object $site, int $user, string $key, ?string $price, ?bool $hidden): void
    {
        $line = collect(self::lines($site, true))->firstWhere('k', $key) ?? PhoneTrade::no('That phone is not in stock any more.', 'value');
        $row = [];
        if ($price !== null) {
            $p = PhoneTrade::pence($price, 'the website price', 'value');
            if ($p === 0) PhoneTrade::no('Type a price above zero, or switch the line off.', 'value');
            $row['price_pence'] = $p === null || $p === $line['pos'] ? null : $p;
        }
        if ($hidden !== null) $row['hidden'] = $hidden;
        DB::table('ra_trade_site_lines')->updateOrInsert(['ra_trade_site_id' => $site->id, 'line_key' => $key], $row + ['updated_at' => now()]);
        PhoneTrade::audit((int) $site->stock_shop_id, $user, 'trade_site.price', ['line' => $key] + $row);
    }

    public static function posPrices(object $site, int $user): void
    {
        DB::table('ra_trade_site_lines')->where('ra_trade_site_id', $site->id)->update(['price_pence' => null, 'updated_at' => now()]);
        PhoneTrade::audit((int) $site->stock_shop_id, $user, 'trade_site.pos_prices', []);
    }

    public static function dir(object $site): string
    {
        return storage_path('app/trade-site/'.(int) $site->id);
    }

    public static function logo(object $site, int $user, UploadedFile $f): void
    {
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][(string) $f->getMimeType()] ?? null;
        $size = @getimagesize($f->getRealPath());
        if (!$ext || !$size || $f->getSize() > 1048576 || max($size[0], $size[1]) > 4000) PhoneTrade::no('Use a PNG, JPG or WebP picture under 1 MB.', 'value');
        if (!is_dir(self::dir($site))) mkdir(self::dir($site), 0750, true);
        $name = 'logo-'.Str::lower(Str::random(16)).'.'.$ext;
        file_put_contents(self::dir($site).'/'.$name, file_get_contents($f->getRealPath()));
        self::save($site, ['logo_file' => $name] + $site->set);
        PhoneTrade::audit((int) $site->stock_shop_id, $user, 'trade_site.logo', []);
    }

    // ---------------------------------------------------------------- stock

    /**
     * Phones in stock now, one line for the same model, size, colour, grade and VAT type. What website orders have asked for and what other
     * shops hold at checkout is already taken off.
     * @return list<array{k:string,i:int,tax:?string,make:string,model:string,type:string,st:string,col:string,g:string,n:int,pos:int,p:int,hidden:bool}>
     */
    public static function lines(object $site, bool $all = false, int $buyer = 0): array
    {
        [$shop, $branch] = [(int) $site->stock_shop_id, (int) $site->ra_branch_id];
        $taxes = PhoneSale::taxes($shop, $branch);
        $units = DB::table('ra_serial_units as u')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->join('ra_phone_products as k', 'k.ra_product_id', '=', 'p.id')->leftJoin('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')
            ->where('u.ra_shop_id', $shop)->where('u.ra_branch_id', $branch)->where('u.status', 'in_stock')->where('p.is_active', 1)
            ->whereNotExists(fn ($q) => $q->from('ra_stripe_stock_reservations as r')->whereColumn('r.serial', 'u.serial')->where('r.ra_shop_id', $shop)->where('r.status', 'reserved'))
            ->get(['p.id', 'p.price_pence', 'i.sale_pence', 'i.tax', 'k.type', 'k.make', 'k.model', 'k.capacity', 'k.grade', 'k.colour']);
        $own = DB::table('ra_trade_site_lines')->where('ra_trade_site_id', $site->id)->get()->keyBy('line_key');
        $gone = self::taken($site, $buyer);
        $out = [];
        foreach ($units->groupBy(fn ($u) => self::key((int) $u->id, $taxes ? ($u->tax ?: 'standard') : null)) as $key => $us) {
            $u = $us[0];
            $pos = (int) $us->max(fn ($x) => (int) ($x->sale_pence ?? $x->price_pence));
            $n = $us->count() - ($gone[$key] ?? 0);
            $hidden = (bool) ($own[$key]->hidden ?? false);
            if ($pos < 1 && !$all) continue;
            if (!$all && ($n < 1 || $hidden)) continue;
            $out[] = ['k' => (string) $key, 'i' => (int) $u->id, 'tax' => $taxes ? ($u->tax ?: 'standard') : null, 'make' => Names::brand((string) $u->make), 'model' => Names::model((string) $u->make, (string) $u->model, (string) $u->type), 'type' => (string) $u->type,
                'st' => Names::size((string) $u->capacity), 'col' => Names::words((string) $u->colour), 'g' => Names::grade((string) $u->grade), 'n' => max(0, $n), 'pos' => $pos, 'p' => (int) ($own[$key]->price_pence ?? $pos), 'hidden' => $hidden];
        }
        return $out;
    }

    public static function key(int $product, ?string $tax): string
    {
        return $product.($tax ? '-'.$tax : '');
    }

    /** What open website orders still wait for, and what other shops hold at checkout. @return array<string, int> */
    private static function taken(object $site, int $buyer): array
    {
        $out = [];
        $rows = DB::table('ra_trade_site_orders as w')->join('ra_phone_orders as o', 'o.id', '=', 'w.ra_phone_order_id')->join('ra_phone_order_lines as l', 'l.ra_phone_order_id', '=', 'o.id')
            ->where('w.ra_trade_site_id', $site->id)->where('o.status', 'open')->whereColumn('l.picked', '<', 'l.quantity')->get(['l.ra_product_id', 'l.tax', 'l.quantity', 'l.picked']);
        foreach ($rows as $l) { $k = self::key((int) $l->ra_product_id, $l->tax); $out[$k] = ($out[$k] ?? 0) + $l->quantity - $l->picked; }
        foreach (DB::table('ra_trade_site_holds')->where('ra_trade_site_id', $site->id)->where('until', '>', now())->where('ra_trade_site_buyer_id', '!=', $buyer)->get() as $h) $out[$h->line_key] = ($out[$h->line_key] ?? 0) + $h->quantity;
        return $out;
    }

    // ---------------------------------------------------------------- what the page needs

    public static function vat(object $site, ?string $tax): string
    {
        return ['margin' => 'VAT margin', 'standard' => 'VAT included', 'reverse' => 'before VAT'][$tax ?? ''] ?? self::VAT[$site->set['vat']] ?? '';
    }

    /** Everything the page shows this visitor. Prices leave the server only for the owner and for shops the owner approved. */
    public static function state(object $site, Visitor $v): array
    {
        $may = $v->maySeePrices();
        $lines = self::lines($site, $v->owner !== null, (int) ($v->buyer->id ?? 0));
        $pics = Pictures::all($site);
        $models = [];
        foreach ($lines as $l) {
            $id = Str::slug($l['model']) ?: 'm'.$l['i'];
            $models[$id] ??= ['id' => $id, 'name' => $l['model'], 'cat' => self::cat($l), 'cols' => []];
            $c = Str::slug($l['col']) ?: 'any';
            $models[$id]['cols'][$c] ??= [$c, $l['col'] ?: 'Any colour', Names::hex($l['col']), Pictures::find($pics, $l['model'], $l['col'])];
        }
        $cats = [];
        foreach ($models as $m) $cats[$m['cat'][0]] = $m['cat'][1];
        $branch = DB::table('ra_branches')->where('id', $site->ra_branch_id)->first();
        $set = $site->set;
        // The shop's own pages: the addresses typed here, or the ones its retail website already uses.
        $pages = RaWebsiteSettings::policies((int) $site->web_shop_id);
        $words = Invoices::settings((int) $site->stock_shop_id);
        return [
            'who' => $v->who(), 'test' => self::test(), 'design' => self::test() ? null : (int) $site->live_design, 'live' => ['design' => (int) $site->live_design, 'host' => $site->live_host],
            'shop' => ['name' => self::name($site), 'logo' => $set['logo_file'] ? '/trade/assets/'.$set['logo_file'] : null, 'mark' => $set['logo'], 'colour' => self::COLOURS[$set['colour']], 'strap' => $set['strap'], 'phone' => $set['phone'] ?: (string) $branch->phone,
                'email' => $set['email'], 'hours' => $set['hours'], 'address' => $set['address'] ?: implode(', ', array_filter([$branch->address, $branch->city, $branch->postcode])), 'town' => (string) $branch->city, 'company' => $set['company'], 'vat' => self::VAT[$set['vat']], 'terms' => $set['terms'] ?: $pages['terms'], 'privacy' => $set['privacy'] ?: $pages['privacy']],
            'models' => array_map(fn ($m) => ['cat' => $m['cat'][0], 'cols' => array_values($m['cols'])] + $m, array_values($models)), 'cats' => $cats,
            'lines' => array_map(fn ($l) => ['k' => $l['k'], 'm' => Str::slug($l['model']) ?: 'm'.$l['i'], 'st' => $l['st'], 'col' => Str::slug($l['col']) ?: 'any', 'g' => $l['g'], 'n' => $l['n'], 'vat' => self::vat($site, $l['tax'])]
                + ($may ? ['p' => $l['p']] : []) + ($v->owner ? ['pos' => $l['pos'], 'hidden' => $l['hidden']] : []), $lines),
            'grades' => Names::GRADES, 'ship' => array_map(fn ($k) => ['on' => (bool) $set['ship'][$k], 'name' => self::SHIPS[$k], 'cost' => (int) ($set['cost'][$k] ?? 0)], array_combine(array_keys(self::SHIPS), array_keys(self::SHIPS))),
            'pays' => array_map(fn ($k) => (bool) $set['pays'][$k], array_combine(array_keys(self::PAYS), array_keys(self::PAYS))),
            'me' => $v->buyer ? ['biz' => $v->buyer->business, 'name' => $v->buyer->contact, 'tel' => $v->buyer->phone, 'email' => $v->buyer->email, 'addr' => $v->buyer->address, 'co' => $v->buyer->company_number, 'vat' => $v->buyer->vat_number]
                + ($v->who() === 'approved' ? ['min' => (int) $v->buyer->min_order_pence, 'account' => (bool) $v->buyer->on_account, 'limit' => (int) $v->buyer->credit_limit_pence, 'left' => $v->buyer->on_account ? Orders::creditLeft($site, $v->buyer) : 0] : []) : null,
            'orders' => $v->who() === 'approved' ? Orders::mine($site, $v->buyer) : [], 'bank' => $v->who() === 'approved' && $set['pays']['bank'] ? (string) $words->bank_details : '',
            'set' => $v->owner ? ['logo' => $set['logo'], 'colour' => $set['colour'], 'vat' => $set['vat'], 'strap' => $set['strap'], 'phone' => $set['phone'], 'email' => $set['email'], 'hours' => $set['hours'], 'address' => $set['address'], 'company' => $set['company'], 'terms' => $set['terms'] ?: (string) $pages['terms'], 'privacy' => $set['privacy'] ?: (string) $pages['privacy'], 'ship' => $set['ship'], 'pays' => $set['pays'], 'cost' => $set['cost'],
                'colours' => array_map(fn ($c) => [$c[0], $c[1], $c[2]], self::COLOURS), 'vats' => ['margin' => 'VAT margin', 'included' => 'VAT included', 'none' => 'Say nothing'], 'domain' => RaWebsiteLive::domain((int) $site->web_shop_id)] : null,
        ];
    }

    public static function name(object $site): string
    {
        return $site->set['name'] ?: (string) DB::table('ra_shops')->where('id', $site->web_shop_id)->value('name');
    }

    /** iPhones and tablets get their own shelf; other phones sit under their make. */
    private static function cat(array $l): array
    {
        if (stripos($l['type'], 'tablet') !== false || str_starts_with($l['model'], 'iPad')) return ['tablets', 'Tablets'];
        if (str_starts_with($l['model'], 'iPhone')) return ['iphone', 'iPhone'];
        return $l['make'] !== '' ? [Str::slug($l['make']), $l['make']] : ['other', 'Other'];
    }

    /** The address where staff open the POS that holds this website's orders. */
    public static function posUrl(object $site, string $path): string
    {
        $host = DB::table(RaFrontendSites::TABLE)->where('ra_shop_id', $site->stock_shop_id)->where('status', 'active')->where('storefront_enabled', false)->orderByDesc('id')->value('host');
        return ($host ? 'https://'.$host : rtrim((string) config('app.url'), '/')).$path;
    }

    /** Where this website opens for its owner: the test address. */
    public static function webUrl(object $site, string $path = '/trade'): ?string
    {
        $h = RaWebsiteLive::previewHost((int) $site->web_shop_id);
        return $h ? 'https://'.$h.$path : null;
    }
}
