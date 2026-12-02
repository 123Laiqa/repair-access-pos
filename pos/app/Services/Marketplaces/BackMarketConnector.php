<?php

namespace App\Services\Marketplaces;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Back Market seller API (https://api.backmarket.dev). Authentication is the token from the seller Back Office
 * (Options → Integrations) sent as "Authorization: Basic <token>".
 */
final class BackMarketConnector implements MarketplaceConnector
{
    public const REGIONS = [
        'uk' => ['https://www.backmarket.co.uk', 'en-gb', 'GBP'],
        'eu' => ['https://www.backmarket.fr', 'en-gb', 'EUR'],
        'us' => ['https://www.backmarket.com', 'en-us', 'USD'],
    ];

    public function __construct(private string $token, private string $region = 'uk', private string $shopLabel = 'RepairAccess') {}

    private function http(): PendingRequest
    {
        [$base, $lang] = self::REGIONS[$this->region] ?? self::REGIONS['uk'];
        return Http::baseUrl($base)->timeout(30)->acceptJson()->withHeaders([
            'Authorization' => 'Basic '.$this->token,
            'Accept-Language' => $lang,
            'User-Agent' => 'BM-RepairAccess-'.preg_replace('/[^A-Za-z0-9]/', '', $this->shopLabel).';RepairAccessPOS',
        ]);
    }

    private function check(Response $r, string $what): Response
    {
        if ($r->status() === 401 || $r->status() === 403) throw ValidationException::withMessages(['marketplace' => 'Back Market did not accept the API token.']);
        if (!$r->successful()) throw ValidationException::withMessages(['marketplace' => 'Back Market could not '.$what.' (HTTP '.$r->status().').']);
        return $r;
    }

    private static function pence(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /** Follow Back Market's paginated lists ("results" + "next"). */
    private function paginate(string $path, array $query = [], int $maxPages = 50): array
    {
        $out = [];
        $page = 1;
        do {
            $r = $this->check($this->http()->get($path, $query + ['page' => $page]), 'load '.$path);
            $out = array_merge($out, $r->json('results') ?? []);
            $page++;
        } while ($r->json('next') && $page <= $maxPages);
        return $out;
    }

    public function verify(): string
    {
        $r = $this->check($this->http()->get('/ws/listings', ['page' => 1, 'page-size' => 1]), 'confirm the connection');
        return 'Connected · '.(int) ($r->json('count') ?? 0).' listing(s)';
    }

    public function listings(): array
    {
        return array_map(fn ($l) => [
            'id' => (string) ($l['listing_id'] ?? $l['id'] ?? ''),
            'sku' => (string) ($l['sku'] ?? ''),
            'title' => (string) ($l['title'] ?? ''),
            'quantity' => isset($l['quantity']) ? (int) $l['quantity'] : null,
            'price_pence' => isset($l['price']) ? self::pence($l['price']) : null,
        ], $this->paginate('/ws/listings'));
    }

    public function updateListing(string $listingId, ?int $quantity, ?int $pricePence): void
    {
        $body = array_filter(['quantity' => $quantity, 'price' => $pricePence === null ? null : number_format($pricePence / 100, 2, '.', '')], fn ($v) => $v !== null);
        if (!$body) return;
        $this->check($this->http()->post('/ws/listings/'.rawurlencode($listingId), $body), 'update the listing');
    }

    public function createListings(array $rows): string
    {
        $csv = "sku;product_id;quantity;warranty_delay;price;state\n";
        foreach ($rows as $r) {
            $csv .= implode(';', [str_replace(';', '', $r['sku']), (string) $r['product_id'], (int) $r['quantity'], 12,
                number_format($r['price_pence'] / 100, 2, '.', ''), (int) $r['grade']])."\n";
        }
        $r = $this->check($this->http()->post('/ws/listings', ['encoding' => 'utf-8', 'delimiter' => ';', 'quotechar' => '"', 'header' => true, 'catalog' => $csv]), 'create the listings');
        return (string) ($r->json('bodymessage') ?? $r->json('task_id') ?? 'submitted');
    }

    public function orders(): array
    {
        $orders = [];
        foreach ([1, 3] as $state) {
            foreach ($this->paginate('/ws/orders', ['state' => $state]) as $o) {
                $addr = $o['shipping_address'] ?? [];
                $orders[] = [
                    'id' => (string) $o['order_id'],
                    'state' => (string) ($o['state'] ?? $state),
                    'customer_name' => trim(($addr['first_name'] ?? '').' '.($addr['last_name'] ?? '')),
                    'customer_email' => $addr['email'] ?? null,
                    'total_pence' => self::pence($o['price'] ?? 0),
                    'currency' => strtoupper((string) ($o['currency'] ?? self::REGIONS[$this->region][2])),
                    'ordered_at' => $o['date_creation'] ?? null,
                    'lines' => array_map(fn ($l) => ['line_id' => (string) ($l['id'] ?? ''), 'sku' => (string) ($l['listing'] ?? $l['sku'] ?? ''),
                        'quantity' => (int) ($l['quantity'] ?? 1), 'price_pence' => self::pence($l['price'] ?? 0), 'title' => (string) ($l['product'] ?? ''),
                        'state' => (string) ($l['state'] ?? '')], $o['orderlines'] ?? []),
                    'raw' => $o,
                ];
            }
        }
        return $orders;
    }

    public function acceptOrder(array $order): void
    {
        foreach ($order['lines'] as $line) {
            $this->check($this->http()->post('/ws/orders/'.rawurlencode($order['id']), ['order_id' => (int) $order['id'], 'new_state' => 2, 'sku' => $line['sku']]), 'accept the order');
        }
    }

    public function shipOrder(array $order, string $trackingNumber, string $carrier): void
    {
        foreach ($order['lines'] as $line) {
            $this->check($this->http()->post('/ws/orders/'.rawurlencode($order['id']), ['order_id' => (int) $order['id'], 'new_state' => 3,
                'sku' => $line['sku'], 'tracking_number' => $trackingNumber, 'shipper' => $carrier]), 'mark the order shipped');
        }
    }

    public function messages(): array
    {
        $out = [];
        foreach ($this->paginate('/ws/sav', ['state' => 0], 10) as $folder) {
            $id = (string) ($folder['id'] ?? '');
            if ($id === '') continue;
            $detail = $this->check($this->http()->get('/ws/sav/'.rawurlencode($id)), 'load customer messages')->json();
            foreach (($detail['messages'] ?? []) as $m) {
                $out[] = ['thread_id' => $id, 'message_id' => (string) ($m['id'] ?? md5($id.json_encode($m))), 'order_id' => (string) ($detail['order_id'] ?? $folder['order_id'] ?? ''),
                    'author' => (string) ($m['author'] ?? $m['sender'] ?? ''), 'body' => (string) ($m['message'] ?? $m['content'] ?? ''),
                    'sent_at' => $m['date_creation'] ?? $m['created_at'] ?? null,
                    'from_customer' => !in_array(strtolower((string) ($m['sender_type'] ?? $m['author_type'] ?? 'customer')), ['merchant', 'seller'], true)];
            }
        }
        return $out;
    }

    public function reply(string $threadId, string $body): void
    {
        $this->check($this->http()->post('/ws/sav/'.rawurlencode($threadId).'/msg', ['message' => $body]), 'send the reply');
    }
}
