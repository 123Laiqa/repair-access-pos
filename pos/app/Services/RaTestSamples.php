<?php

namespace App\Services;

use App\Models\User;
use App\Services\AgentPro\EvaVoice;
use App\Support\{RaDedicatedStorefront, RaStaffPortalOrigin, StorefrontTenant};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema, Validator};
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Made-up stock for the shops' test websites (owner, 31 Dec 2026: "these test stocks are not going live").
 *
 * The samples exist only in this file. They are added to the answer a signed testweb. address gives, so stock, stock value,
 * reports, till, sheets, marketplaces, search pages and the main website, which all read the shop's own tables, never see them.
 * A section shows samples only until the shop has something of its own in it.
 *
 * A sample order goes to its own table, never to the website orders: no stock moves, no payment can start, no email is sent.
 */
final class RaTestSamples
{
    public const TABLE = 'ra_sample_orders';
    private const CHANNELS = ['buy', 'sell', 'accessories'];
    private const ID = 900000000; // sample models and conditions are numbered from here, far above real ones
    private const ORDERS_AN_HOUR = 60;
    private const PAGE = 'function sourceProducts()'; // the page test-samples.js knows how to label

    /** key => [name, type] */
    private const MODELS = [
        1 => ['Sample Phone One', 'Mobile Phones'],
        2 => ['Sample Phone Plus', 'Mobile Phones'],
        3 => ['Sample Tablet Ten', 'Tablets'],
        4 => ['Sample Laptop Air', 'Laptops'],
        5 => ['Sample Watch Go', 'Smartwatches'],
        6 => ['Sample Phone Mini', 'Mobile Phones'],
        7 => ['Sample Phone Max', 'Mobile Phones'],
        8 => ['Sample Tablet Mini', 'Tablets'],
        9 => ['Sample Laptop Pro', 'Laptops'],
        10 => ['Sample Games Console', 'Gaming'],
    ];
    /** model, storage, colour, condition, pence */
    private const BUY = [
        [1, 128, 'Black', 'Very Good', 14900], [2, 256, 'Silver', 'Brand New', 29900], [6, 64, 'Blue', 'Good', 9900], [7, 512, 'Black', 'Excellent', 39900],
        [3, 64, 'Grey', 'Very Good', 9900], [8, 128, 'Blue', 'Excellent', 17900], [4, 256, 'Silver', 'Excellent', 24900], [9, 512, 'Grey', 'Very Good', 44900],
        [10, 512, 'White', 'Good', 19900], [5, null, 'Black', 'Good', 5900],
    ];
    /** model, storage, pence for each condition below */
    private const SELL = [
        [1, 128, [9000, 7000, 3000]], [1, 256, [11000, 8500, 3500]], [2, 256, [18000, 14000, 6000]], [6, 64, [5000, 3500, 1000]], [7, 512, [25000, 20000, 9000]], [3, 64, [6000, 4500, 1500]],
        [8, 128, [9500, 7500, 2500]], [4, 256, [15000, 11000, 4000]], [9, 512, [28000, 22000, 8000]], [10, 512, [12000, 9000, 4000]], [5, null, [3000, 2000, 500]],
    ];
    private const CONDITIONS = [
        ['Excellent', ['Works fully.', 'No marks you can see at arm’s length.']],
        ['Good', ['Works fully.', 'Light marks on the screen or body.']],
        ['Broken screen', ['Switches on.', 'The screen glass is cracked.']],
    ];
    /** name, type, pence, the models it fits (none: fits every device) */
    private const ACCESSORIES = [
        ['Sample Clear Case for Phone One', 'Cases', 999, [1]], ['Sample Grip Case for Phone Plus', 'Cases', 1299, [2]], ['Sample Folio Case for Tablet Ten', 'Cases', 1599, [3]],
        ['Sample Screen Protector for Phone One', 'Screen Protectors', 799, [1]], ['Sample Screen Protector for Phone Max', 'Screen Protectors', 899, [7]],
        ['Sample 20W Charger', 'Chargers', 1499, []], ['Sample Charging Cable 1m', 'Cables', 599, []], ['Sample Wireless Earbuds', 'Audio', 1999, []],
        ['Sample Headphones', 'Audio', 2499, []], ['Sample Power Bank', 'Power Banks', 1799, []],
    ];

    // ---- where ----

    /** This request came through the shop's own signed testweb. address, and the shop is named in the setting. */
    public static function on(int $shop): bool
    {
        if (!EvaVoice::named((string) config('ra_test_samples.shops'), $shop)) return false;
        $host = (string) StorefrontTenant::domain();
        $site = RaStaffPortalOrigin::site();
        return RaCollectionRollout::isTestweb($host) && StorefrontTenant::bound() && StorefrontTenant::shop() === $shop
            && $site && $site->host === $host && (int) $site->ra_shop_id === $shop && $site->status === 'active'
            && $site->storefront_enabled && !($site->preview_only ?? false)
            && request()->isSecure() && request()->getHost() === $host
            && request()->attributes->get(RaDedicatedStorefront::ORIGIN) === true
            && request()->attributes->get(RaDedicatedStorefront::CUSTOMER) === true
            && Schema::hasTable(self::TABLE) && self::canLabel($shop, $host);
    }

    /** A design that cannot show the "Sample" label gets no samples. The standard page and the shops' own designs can. */
    private static function canLabel(int $shop, string $host): bool
    {
        $design = RaThemeStore::templateForHost($shop, $host) ?? RaWebsiteLive::liveTemplate($shop);
        return $design === null || str_contains($design, self::PAGE);
    }

    /** The samples to add to this shop's catalogue. $items and $quotes are everything the shop has of its own. */
    public static function add(int $shop, array $items, array $quotes): array
    {
        if (!self::on($shop)) return [];
        $show = RaWebsiteSections::publicSections($shop) ?? self::CHANNELS;
        // A sold-out listing is not live stock. An offer to buy a customer's device, or a price on request, is.
        $own = array_column($quotes, 'channel');
        foreach ($items as $i) if ($i['channel'] === 'sell' || ($i['stock'] ?? 0) > 0) $own[] = $i['channel'];
        if (!self::sellBranches($shop)) $own[] = 'sell'; // the shop takes no trade-ins at any branch
        return array_values(array_filter(self::all(), fn ($s) => in_array($s['channel'], $show, true) && !in_array($s['channel'], $own, true)));
    }

    /** @return array<int, string> public branches that take devices from customers */
    private static function sellBranches(int $shop): array
    {
        return array_diff_key(StorefrontTenant::branches()->pluck('name', 'id')->all(), array_flip(WebsiteFulfilment::profile($shop)['tradeDisabled']));
    }

    private static function all(): array
    {
        $stock = array_fill_keys(StorefrontTenant::branches()->pluck('id')->all(), 5);
        $sold = ['brand' => 'Sample', 'stock' => 5, 'branchStock' => (object) $stock, 'serialized' => false, 'sample' => true];
        $gb = fn (?int $n) => $n ? $n.'GB' : '';
        $out = [];
        foreach (self::BUY as $n => [$m, $storage, $colour, $grade, $pence]) {
            $out[] = ['id' => 'sample-buy-'.($n + 1), 'channel' => 'buy', 'modelId' => self::ID + $m, 'cat' => self::MODELS[$m][1],
                'name' => implode(' · ', array_filter([self::MODELS[$m][0], $gb($storage), $colour, $grade])), 'price' => $pence / 100,
                'storage' => $gb($storage), 'colour' => $colour, 'grade' => $grade, 'compatibleDevices' => [], 'universal' => true, 'models' => []] + $sold;
        }
        foreach (self::ACCESSORIES as $n => [$name, $type, $pence, $fits]) {
            $out[] = ['id' => 'sample-accessory-'.($n + 1), 'channel' => 'accessories', 'modelId' => null, 'cat' => $type, 'name' => $name, 'price' => $pence / 100,
                'storage' => '', 'colour' => null, 'grade' => null, 'universal' => !$fits, 'models' => array_map(fn ($m) => self::MODELS[$m][0], $fits),
                'compatibleDevices' => array_map(fn ($m) => ['id' => self::ID + $m, 'name' => self::MODELS[$m][0], 'type' => self::MODELS[$m][1], 'brand' => 'Sample'], $fits)] + $sold;
        }
        foreach (self::SELL as $n => [$m, $storage, $prices]) foreach (self::CONDITIONS as $c => [$condition, $bullets]) {
            $row = ['id' => 'sample-sell-'.($n * count(self::CONDITIONS) + $c + 1), 'channel' => 'sell', 'modelId' => self::ID + $m, 'name' => self::MODELS[$m][0],
                'brand' => 'Sample', 'cat' => self::MODELS[$m][1], 'storage' => $gb($storage), 'memory' => '', 'colour' => '',
                'conditionId' => self::ID + $c + 1, 'condition' => $condition, 'conditionBullets' => $bullets, 'price' => $prices[$c] / 100];
            $out[] = $row + ['offerVersion' => hash('sha256', json_encode($row, JSON_THROW_ON_ERROR)), 'grade' => $condition, 'sample' => true];
        }
        return $out;
    }

    /** The label, the line under the menu and "Pay at Store only". The server decides everything again when an order arrives. */
    public static function page(string $html, int $shop, string $nonce): string
    {
        if (!str_contains($html, self::PAGE) || ($at = strripos($html, '</body>')) === false || !self::on($shop)) return $html;
        return substr_replace($html, '<script nonce="'.$nonce.'">'.file_get_contents(resource_path('views/ra/website/test-samples.js')).'</script>', $at, 0);
    }

    // ---- orders ----

    /** Does this website request name a sample? Asked on every address, so a sample can never reach the real order code. */
    public static function asked(array $input): bool
    {
        $ids = [$input['model'] ?? null];
        foreach (is_array($input['items'] ?? null) ? $input['items'] : [] as $line) $ids[] = is_array($line) ? ($line['id'] ?? null) : null;
        foreach ($ids as $id) if (is_string($id) && str_starts_with($id, 'sample-')) return true;
        return false;
    }

    /** Saves a sample order as a test. Moves no stock, books no visit, opens no payment and sends no email. */
    public static function submit(array $input): array
    {
        $shop = StorefrontTenant::shop();
        if (!self::on($shop)) self::reject('Samples can only be ordered on the test website.');
        if (!in_array($input['type'] ?? null, ['buy', 'sell'], true)) self::reject('Samples cannot be part of an exchange or a repair. Please order them on their own.');
        if (($input['method'] ?? null) !== 'store' || !in_array($input['retail_payment'] ?? 'pay_at_store', ['pay_at_store'], true)) self::reject('Samples are Pay at Store only.');
        $buy = $input['type'] === 'buy';
        if ($buy) RaAccessoriesTheme::assertRetailOrdersOpen($shop, request()->getHost()); // trade-only websites take no retail orders
        $d = Validator::make($input, ['key' => 'required|uuid', 'type' => 'required', 'name' => 'required|string|min:2|max:160', 'email' => 'required|email:rfc|max:200',
            'phone' => ['required', 'string', 'regex:/^[+0-9() .-]{7,32}$/D'], 'notes' => 'nullable|string|max:1000', 'terms' => 'accepted',
            'branch' => 'nullable|integer|min:1', 'total' => 'required|integer|min:1'] + ($buy ? [
            'items' => 'required|array|list|max:30', 'items.*.id' => 'required|string|distinct', 'items.*.qty' => 'required|integer|min:1|max:5', 'items.*.price' => 'required|integer',
        ] : [
            'model' => 'required|string|max:32', 'ownership' => 'accepted', 'payout' => ['required', Rule::in(['cash', 'bank', 'credit'])],
            'condition_id' => 'required|integer', 'offer_version' => 'required|string', 'visit' => ['required', 'string', 'regex:/^(walk-in|\d{4}-\d{2}-\d{2} \d{2}:\d{2})$/D'],
        ]))->validate();
        $d['email'] = strtolower(trim($d['email']));
        $print = hash('sha256', json_encode($d, JSON_THROW_ON_ERROR));
        // The same order sent twice gives the same reference.
        if ($row = self::row($shop, $d['key'])) return self::receipt($row, $print);

        $branches = $buy ? StorefrontTenant::branches()->pluck('name', 'id')->all() : self::sellBranches($shop);
        $branch = (int) ($d['branch'] ?? StorefrontTenant::branch());
        if (!isset($branches[$branch])) self::reject('Choose an active branch for this shop.');
        // Read again now: the shop may have added its own stock since the page was opened.
        $there = array_column(self::add($shop, StorefrontCatalogue::items(true), StorefrontCatalogue::$quotes), null, 'id');
        $lines = [];
        foreach ($buy ? $d['items'] : [['id' => $d['model'], 'qty' => 1, 'price' => $d['total']]] as $line) {
            if (!str_starts_with($line['id'], 'sample-')) self::reject('Samples and real stock cannot be ordered together. Please order them separately.');
            $p = $there[$line['id']] ?? null;
            if (!$p || ($p['channel'] === 'sell') === $buy) self::reject('This sample is no longer shown, because the shop has its own stock now. Please refresh the page.');
            $pence = (int) round($p['price'] * 100);
            if ($pence !== (int) $line['price']) self::reject('A price has changed. Please refresh the page.');
            if (!$buy && ((int) $d['condition_id'] !== $p['conditionId'] || !hash_equals($p['offerVersion'], $d['offer_version']))) self::reject('Choose the condition again.');
            $lines[] = ['name' => implode(' · ', array_filter($buy ? [$p['name']] : [$p['name'], $p['storage'], $p['condition']])), 'qty' => (int) $line['qty'], 'unit_pence' => $pence];
        }
        $total = array_sum(array_map(fn ($l) => $l['qty'] * $l['unit_pence'], $lines));
        if ($total !== (int) $d['total']) self::reject('The total has changed. Please refresh the page.');
        if (DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('created_at', '>=', now()->subHour())->count() >= self::ORDERS_AN_HOUR) self::reject('Too many test orders. Please try again later.');
        DB::table(self::TABLE)->insertOrIgnore(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'request_key' => $d['key'], 'fingerprint' => $print,
            'reference' => 'TEST-'.strtoupper(bin2hex(random_bytes(6))), 'kind' => $d['type'], 'customer_name' => $d['name'], 'customer_email' => $d['email'], 'customer_phone' => $d['phone'],
            'details' => json_encode(['items' => $lines, 'notes' => $d['notes'] ?? '', 'visit' => $d['visit'] ?? null, 'payout' => $d['payout'] ?? null], JSON_THROW_ON_ERROR),
            'total_pence' => $total, 'created_at' => now(), 'updated_at' => now()]);
        return self::receipt(self::row($shop, $d['key']), $print);
    }

    private static function row(int $shop, string $key): ?object
    {
        return DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('request_key', $key)->first();
    }

    private static function receipt(object $row, string $print): array
    {
        if (!hash_equals($row->fingerprint, $print)) self::reject('Start a new request for these changed details.');
        return ['ref' => $row->reference, 'type' => $row->kind, 'total' => (int) $row->total_pence, 'status' => 'test', 'email' => 'disabled', 'method' => 'store',
            'branch' => DB::table('ra_branches')->where('id', $row->ra_branch_id)->value('name'), 'sample' => true];
    }

    /** "Check status" on the test website. Null when the reference and email are not a sample order of this shop. */
    public static function status(string $ref, string $email): ?array
    {
        $ref = strtoupper(trim($ref));
        if (!str_starts_with($ref, 'TEST-') || !self::on($shop = StorefrontTenant::shop())) return null;
        return DB::table(self::TABLE)->where('ra_shop_id', $shop)->where('reference', $ref)->where('customer_email', strtolower(trim($email)))->exists()
            ? ['ref' => $ref, 'status' => 'Test order received. Nothing is reserved and nothing is owed.'] : null;
    }

    /** The newest test orders for POS > Website requests, for the branches this person works in. */
    public static function forStaff(User $user): Collection
    {
        if (!Schema::hasTable(self::TABLE)) return collect();
        return DB::table(self::TABLE)->where('ra_shop_id', $user->ra_shop_id)->whereIn('ra_branch_id', StorefrontRequests::branchesOf($user))
            ->when($user->ra_role === 'cashier', fn ($q) => $q->where('kind', 'buy'))->orderByDesc('id')->limit(20)->get();
    }

    public static function tidy(): int
    {
        return Schema::hasTable(self::TABLE) ? DB::table(self::TABLE)->where('created_at', '<', now()->subDays((int) config('ra_test_samples.keep_days')))->delete() : 0;
    }

    private static function reject(string $text): never
    {
        throw ValidationException::withMessages(['request' => $text]);
    }
}
