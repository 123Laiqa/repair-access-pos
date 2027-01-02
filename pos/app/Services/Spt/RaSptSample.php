<?php

namespace App\Services\Spt;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

/**
 * A practice copy of the old dashboard with made-up records, for our own test shop only (owner, 26 Dec 2026: "We need to make
 * Eva test by ourselves"). It answers in the shapes SPT's service uses and never contacts it: no app, website or customer is reached.
 */
final class RaSptSample
{
    private const KEY = 'ra_spt_sample:3';

    private static function id(string $kind, int $n): string
    {
        return substr(md5("sample $kind"), 0, 20).sprintf('%04x', $n);
    }

    public static function start(): array
    {
        $at = '2026-12-01T09:00:00.000Z';
        $brands = $devices = $models = $products = $prices = [];
        $lists = [['_id' => self::id('list', 1), 'name' => 'Sample retail', 'description' => 'Made up', 'isActive' => true, 'isDefaultForWebsite' => true, 'discountPercentage' => 0],
            ['_id' => self::id('list', 2), 'name' => 'Sample trade', 'description' => 'Made up', 'isActive' => true, 'isDefaultForWebsite' => false, 'discountPercentage' => 10]];
        foreach (['Apple' => ['iPhone' => ['iPhone 13', 'iPhone 14', 'iPhone 15']], 'Samsung' => ['Galaxy S' => ['Galaxy S22', 'Galaxy S23']]] as $b => $ds) {
            $brands[] = $brand = ['_id' => self::id('brand', count($brands) + 1), 'name' => $b, 'description' => 'Sample', 'categories' => ['Display', 'Parts'], 'isActive' => true, 'order' => count($brands)];
            foreach ($ds as $d => $ms) {
                $devices[] = $device = ['_id' => self::id('device', count($devices) + 1), 'name' => $d, 'brand' => ['_id' => $brand['_id'], 'name' => $b], 'categories' => ['Display', 'Parts'], 'isActive' => true, 'order' => 0];
                foreach ($ms as $i => $m) {
                    $models[] = $model = ['_id' => self::id('model', count($models) + 1), 'name' => $m, 'brand' => ['_id' => $brand['_id'], 'name' => $b], 'device' => ['_id' => $device['_id'], 'name' => $d], 'categories' => ['Display', 'Parts'], 'releaseYear' => 2021 + $i, 'isActive' => true, 'order' => $i];
                    foreach ([['OLED screen', 'Display', 12], ['Battery', 'Parts', 30], ['Charging port', 'Parts', 8]] as $j => [$p, $c, $stock]) {
                        $products[] = $product = ['_id' => self::id('product', count($products) + 1), 'name' => "$m $p", 'sku' => 'SAMPLE-'.(100 + count($products)), 'category' => $c, 'brand' => $model['brand'], 'device' => $model['device'],
                            'model' => ['_id' => $model['_id'], 'name' => $m], 'stock' => $stock, 'isActive' => true, 'order' => $j, 'updatedAt' => $at];
                        foreach ($lists as $l) foreach (['web', 'app'] as $ch) $prices[] = ['itemId' => $product['_id'], 'itemType' => 'Product', 'priceListId' => $l['_id'], 'channel' => $ch, 'price' => 20 + 5 * $j];
                    }
                }
            }
        }
        $cat = ['_id' => self::id('category', 1), 'name' => 'Sample cases', 'description' => 'Made up', 'isActive' => true];
        $user = ['_id' => self::id('customer', 1), 'name' => 'Sample Buyer'];
        // Recent, so the first page has something in it.
        $ago = fn (int $h) => now()->utc()->subHours($h)->format('Y-m-d\TH:i:s.v\Z');
        $line = fn (int $n, int $q) => ['productId' => $products[$n]['_id'], 'name' => $products[$n]['name'], 'price' => 20 + 5 * ($n % 3), 'quantity' => $q];
        $order = fn (int $n, int $h, string $st, string $pay, array $items) => ['_id' => self::id('order', $n), 'orderId' => "SAMPLE-$n", 'user' => $user, 'createdAt' => $ago($h), 'items' => $items,
            'total' => array_sum(array_map(fn ($i) => $i['price'] * $i['quantity'], $items)) + 7, 'paymentStatus' => $pay, 'paymentMethod' => 'card', 'orderStatus' => $st];
        $ask = fn (int $n, string $shop, string $own, int $h) => ['_id' => self::id('ask', $n), 'businessName' => $shop, 'ownerName' => $own, 'email' => "shop$n@example.test", 'contact' => '07700 90000'.$n,
            'address' => ['line1' => "$n Sample Street", 'town' => 'Sampletown', 'postcode' => 'ZZ1 1ZZ'], 'businessType' => 'Phone shop', 'createdAt' => $ago($h), 'status' => 'pending'];
        return ['brands' => $brands, 'devices' => $devices, 'models' => $models, 'products' => $products, 'price-lists' => $lists, 'product-prices' => $prices, 'category' => [$cat],
            'accessory-product' => [['_id' => self::id('accessory', 1), 'name' => 'Sample clear case', 'sku' => 'SAMPLE-900', 'categoryId' => ['_id' => $cat['_id'], 'name' => $cat['name']], 'price' => ['basic' => 5], 'stock' => 20, 'isActive' => true]],
            'orders' => [['_id' => self::id('order', 1), 'orderId' => 'SAMPLE-1', 'user' => $user, 'createdAt' => $at, 'items' => [['name' => 'Sample item', 'quantity' => 1]], 'total' => 25, 'paymentStatus' => 'paid', 'paymentMethod' => 'card', 'orderStatus' => 'pending'],
                $order(2, 2, 'pending', 'paid', [$line(0, 3), $line(1, 5)]), $order(3, 20, 'pending', 'pending', [$line(2, 2)]), $order(4, 70, 'Shipped', 'paid', [$line(4, 4)])],
            'verification' => [$ask(1, 'Sample Lantern Phones', 'Sample Owner', 3), $ask(2, 'Sample Corner Mobiles', 'Sample Manager', 26), $ask(3, 'Sample Harbour Phones', 'Sample Partner', 50)],
            'device-login-requests' => [['_id' => self::id('login', 1), 'userName' => 'Sample Buyer', 'email' => 'buyer@example.test', 'devicePlatform' => 'android', 'createdAt' => $ago(1), 'expiresAt' => $ago(-47), 'status' => 'pending']],
            'queries' => [['_id' => self::id('ticket', 1), 'ticketNumber' => 'SAMPLE-T1', 'subject' => 'Can I add to my order?', 'name' => 'Sample Buyer', 'status' => 'open', 'message' => 'Can I add 5 batteries?', 'messages' => [], 'createdAt' => $ago(2), 'lastMessageAt' => $ago(2), 'unreadByAdmin' => true]],
            'customers' => [$user + ['email' => 'buyer@example.test', 'phone' => '07700 900000', 'verificationStatus' => 'approved', 'isActive' => true, 'discountType' => 'none', 'discountValue' => 0]]];
    }

    private static function reply(int $status, array $json): Response
    {
        return new Response(new \GuzzleHttp\Psr7\Response($status, ['Content-Type' => 'application/json'], (string) json_encode($json)));
    }

    public static function answer(string $method, string $path, array $data): Response
    {
        $all = Cache::get(self::KEY) ?: self::start();
        $p = explode('/', trim((string) parse_url($path, PHP_URL_PATH), '/'));
        if ($p === ['products', 'price-management']) $p = ['products'];
        [$kind, $id, $then] = [$p[0], $p[1] ?? '', $p[2] ?? ''];
        if ($path === '/product-prices/set') {
            foreach ($all['product-prices'] as $k => $x) if ([$x['itemId'], $x['priceListId'], $x['channel']] === [$data['itemId'], $data['priceListId'], $data['channel']]) unset($all['product-prices'][$k]);
            $all['product-prices'] = array_values($all['product-prices']);
            $all['product-prices'][] = $data;
            return self::keep($all, $data);
        }
        if ($path === '/verification/approve') [$id, $data, $method] = [$data['requestId'] ?? '', ['status' => 'accepted', 'priceListId' => collect($all['price-lists'])->firstWhere('_id', $data['priceListId'] ?? '')], 'PUT'];
        if ($kind === 'device-login-requests' && in_array($then, ['approve', 'reject'], true)) $data = ['status' => $then === 'approve' ? 'approved' : 'rejected'];
        if ($kind === 'verification' && in_array($then, ['reject', 'details'], true)) $data = $then === 'reject' ? ['status' => 'rejected'] : $data;
        $list = $all[$kind] ?? null;
        // Messages, approvals, tickets and the like: nothing to show, and nothing is sent.
        if ($list === null) return self::reply(200, $method === 'GET' ? ['data' => [], 'pagination' => ['total' => 0]] : ['ok' => true]);
        // The steps with an address of their own.
        if ($method !== 'GET' && ($did = self::step($all, $kind, $id, $then, $data))) return self::keep($all, $did);
        $at = array_search($id, array_column($list, '_id'), true);
        // SPT is told "priceListId" and answers with "priceList".
        if ($kind === 'product-prices') $list = array_map(fn ($x) => $x + ['priceList' => $x['priceListId']], $list);
        if ($method === 'GET') return $id === '' ? self::reply(200, ['data' => $list, 'pagination' => ['total' => count($list)]]) : ($at === false ? self::reply(404, ['message' => 'Not found']) : self::reply(200, ['data' => $list[$at]]));
        if ($id === 'reorder') {
            $place = array_flip($data['orderedIds'] ?? []);
            foreach ($list as $k => $x) if (isset($place[$x['_id']])) $list[$k]['order'] = $place[$x['_id']];
            $all[$kind] = $list;
            return self::keep($all, []);
        }
        $named = fn (string $of, string $x) => ['_id' => $x, 'name' => collect($all[$of] ?? [])->firstWhere('_id', $x)['name'] ?? ''];
        foreach (['brand' => 'brands', 'device' => 'devices', 'model' => 'models'] as $f => $of) if (is_string($data[$f] ?? null)) $data[$f] = $named($of, $data[$f]);
        $data['updatedAt'] = now()->utc()->format('Y-m-d\TH:i:s.v\Z');
        if ($method === 'POST' && $id === '') {
            $new = ['_id' => bin2hex(random_bytes(12))] + $data + ['order' => count($list), 'isActive' => true];
            $all[$kind][] = $new;
            return self::keep($all, $new, 201);
        }
        if ($at === false) return self::reply(404, ['message' => 'Not found']);
        if ($method === 'DELETE') unset($all[$kind][$at]);
        elseif ($then === 'status' && $kind === 'orders') $all[$kind][$at]['orderStatus'] = $data['status'];
        else $all[$kind][$at] = $data + $list[$at];
        $all[$kind] = array_values($all[$kind]);
        return self::keep($all, $all[$kind][$at] ?? []);
    }

    /** Approving a shop or a device, answering a ticket, and a customer's discount. Changes $all; null when it is something else. */
    private static function step(array &$all, string $kind, string $id, string $then, array $data): ?array
    {
        $approve = $kind === 'verification' && $id === 'approve';
        $at = array_search($approve ? ($data['requestId'] ?? '') : $id, array_column($all[$kind], '_id'), true);
        if ($at === false) return null;
        $one = &$all[$kind][$at];
        if ($approve) $one = ['status' => 'accepted', 'priceListId' => collect($all['price-lists'])->firstWhere('_id', $data['priceListId'] ?? '')] + $one;
        elseif ($kind === 'device-login-requests' && in_array($then, ['approve', 'reject'], true)) $one['status'] = $then === 'approve' ? 'approved' : 'rejected';
        elseif ($kind === 'queries' && $then === 'messages') {
            $one['messages'][] = ['senderType' => 'admin', 'body' => $data['body'] ?? '', 'createdAt' => $one['lastMessageAt'] = now()->utc()->format('Y-m-d\TH:i:s.v\Z')];
            $one['unreadByAdmin'] = false;
        } elseif ($kind === 'queries' && $then === 'status') $one = ['status' => $data['status'], 'unreadByAdmin' => false] + $one;
        else return null;
        return $one;
    }

    private static function keep(array $all, array $one, int $status = 200): Response
    {
        Cache::put(self::KEY, $all, now()->addDays(14)); // goes back to the start by itself
        return self::reply($status, ['data' => $one]);
    }
}
