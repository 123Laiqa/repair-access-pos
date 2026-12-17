<?php

namespace App\Services\Spt;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Read-only view of SPT Manchester's app admin inside the POS (App Management). Mirrors SPT's own menus so staff
 * find things where they expect them. Only GET requests are ever sent, the token is read from the environment and
 * never shown, customer contact details are masked, and every action that changes something stays in SPT's admin.
 */
class RaSptDashboard
{
    /** SPT's menu, in SPT's order. Columns are [field path(s) => label]; 'mask' marks contact details. */
    public const PAGES = [
        'dashboard' => ['group' => 'Dashboard', 'label' => 'Dashboard', 'kind' => 'summary'],
        'users' => ['group' => 'Roles and Users', 'label' => 'Users', 'columns' => ['name' => 'Name', 'email' => 'Email', 'role|role.name' => 'Role', 'status' => 'Status'], 'mask' => ['email' => 'email']],
        'roles' => ['group' => 'Roles and Users', 'label' => 'Roles', 'columns' => ['name' => 'Role', 'users_count' => 'Users']],
        'brands' => ['group' => 'Device Management', 'label' => 'Brands', 'columns' => ['name' => 'Brand', 'status' => 'Status']],
        'devices' => ['group' => 'Device Management', 'label' => 'Devices', 'columns' => ['name' => 'Device', 'brand|brand.name' => 'Brand', 'status' => 'Status']],
        'models' => ['group' => 'Device Management', 'label' => 'Models', 'columns' => ['name' => 'Model', 'device|device.name' => 'Device', 'brand|brand.name' => 'Brand', 'status' => 'Status']],
        'products' => ['group' => 'Device Management', 'label' => 'Products', 'columns' => ['name' => 'Product', 'sku' => 'SKU', 'price' => 'Price', 'stock|quantity' => 'Stock (read-only)', 'status' => 'Status']],
        'accessory-categories' => ['group' => 'Accessories Management', 'label' => 'Categories', 'columns' => ['name' => 'Category', 'products_count' => 'Products', 'status' => 'Status']],
        'accessory-products' => ['group' => 'Accessories Management', 'label' => 'Products', 'columns' => ['name' => 'Product', 'category|category.name' => 'Category', 'price' => 'Price', 'stock|quantity' => 'Stock (read-only)', 'status' => 'Status']],
        'price-lists' => ['group' => 'Pricing', 'label' => 'Price Lists', 'columns' => ['name' => 'Price list', 'customer_type|type' => 'For', 'status' => 'Status']],
        'product-pricing' => ['group' => 'Pricing', 'label' => 'Product Pricing', 'columns' => ['product|product.name' => 'Product', 'price_list|price_list.name' => 'Price list', 'price' => 'Price']],
        'website-pricing' => ['group' => 'Pricing', 'label' => 'Website Pricing', 'columns' => ['product|product.name' => 'Product', 'price' => 'Website price', 'status' => 'Status']],
        'app-content' => ['group' => 'App Content', 'label' => 'App Content', 'columns' => ['title|name' => 'Title', 'type' => 'Type', 'status' => 'Status', 'updated_at' => 'Updated']],
        'push-notifications' => ['group' => 'App Content', 'label' => 'Push Notifications', 'columns' => ['title' => 'Title', 'audience' => 'Audience', 'sent_at|created_at' => 'Sent', 'status' => 'Status']],
        'business-verification' => ['group' => 'Verification', 'label' => 'Business Verification', 'columns' => ['business_name|company_name|name' => 'Business', 'email' => 'Email', 'status' => 'Status', 'created_at' => 'Requested'], 'mask' => ['email' => 'email']],
        'device-logins' => ['group' => 'Verification', 'label' => 'New Device Logins', 'columns' => ['customer|customer.name|user.name' => 'Account', 'device|device_name' => 'Device', 'status' => 'Status', 'created_at' => 'When']],
        'app-customers' => ['group' => 'Customers', 'label' => 'App Customers', 'columns' => ['name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'status' => 'Status'], 'mask' => ['email' => 'email', 'phone' => 'phone']],
        'referrals' => ['group' => 'Customers', 'label' => 'Referral Program', 'columns' => ['referrer|referrer.name' => 'Referrer', 'referred|referred.name' => 'Referred', 'reward' => 'Reward', 'status' => 'Status']],
        'orders' => ['group' => 'Orders', 'label' => 'Orders', 'columns' => ['order_id|order_number|id' => 'Order ID', 'customer|customer.name|customer_name' => 'Customer', 'date|created_at' => 'Date', 'items|items_count' => 'Items', 'total' => 'Total', 'payment|payment_status' => 'Payment', 'method|payment_method' => 'Method', 'status' => 'Status'],
            'statuses' => ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled']],
        'delivery-types' => ['group' => 'Orders', 'label' => 'Delivery Types', 'columns' => ['name' => 'Delivery type', 'price' => 'Price', 'status' => 'Status']],
        'ads' => ['group' => 'Marketing', 'label' => 'Ads Management', 'columns' => ['title|name' => 'Ad', 'placement' => 'Placement', 'starts_at' => 'Starts', 'ends_at' => 'Ends', 'status' => 'Status']],
        'support-tickets' => ['group' => 'Support', 'label' => 'Support Tickets', 'columns' => ['id|ticket_id' => 'Ticket', 'subject' => 'Subject', 'customer|customer.name' => 'Customer', 'status' => 'Status', 'updated_at' => 'Updated']],
    ];

    public static function enabled(): bool
    {
        return (bool) config('ra_spt.enabled');
    }

    /** API address and token are both set, and the address is https. */
    public static function configured(): bool
    {
        $url = (string) config('ra_spt.base_url');
        return str_starts_with(strtolower($url), 'https://') && filter_var($url, FILTER_VALIDATE_URL) && (string) config('ra_spt.token') !== '';
    }

    public static function endpoint(string $page): ?string
    {
        $path = trim((string) (config('ra_spt.endpoints.'.$page) ?? ''));
        // Relative paths only, so a setting can never send the token to another host.
        if ($path === '' || preg_match('#^[a-z][a-z0-9+.-]*:|^//|\.\.|\s#i', $path)) return null;
        return '/'.ltrim($path, '/');
    }

    public static function connected(string $page): bool
    {
        return self::configured() && self::endpoint($page) !== null;
    }

    /**
     * Reads one page from SPT. Returns ['ok' => bool, 'rows' => [...], 'summary' => [...], 'total' => ?int, 'error' => ?string].
     * Only GET. Errors never include the token or the response body.
     */
    public function fetch(string $page, int $pageNo = 1, string $search = '', string $status = ''): array
    {
        $def = self::PAGES[$page] ?? null;
        if (!$def) return ['ok' => false, 'rows' => [], 'summary' => [], 'total' => null, 'error' => 'Unknown page.'];
        if (!self::connected($page)) return ['ok' => false, 'rows' => [], 'summary' => [], 'total' => null, 'error' => null];
        $query = array_filter(['page' => max(1, $pageNo), 'per_page' => (int) config('ra_spt.page_size', 50),
            'search' => mb_substr(trim($search), 0, 100), 'status' => in_array($status, $def['statuses'] ?? [], true) ? $status : ''], fn ($v) => $v !== '' && $v !== null);
        $key = 'ra_spt:'.$page.':'.md5(json_encode($query));
        try {
            $json = Cache::remember($key, max(0, (int) config('ra_spt.cache_seconds', 60)), function () use ($page, $query) {
                $res = Http::baseUrl(rtrim((string) config('ra_spt.base_url'), '/'))->withToken((string) config('ra_spt.token'))
                    ->acceptJson()->timeout(max(2, (int) config('ra_spt.timeout', 8)))->withOptions(['allow_redirects' => false])
                    ->get(self::endpoint($page), $query);
                if (!$res->successful()) throw new \RuntimeException('HTTP '.$res->status());
                $json = $res->json();
                if (!is_array($json)) throw new \RuntimeException('Not JSON');
                return $json;
            });
        } catch (\Throwable $e) {
            Log::warning('SPT dashboard read failed', ['page' => $page, 'reason' => mb_substr($e->getMessage(), 0, 60)]);
            return ['ok' => false, 'rows' => [], 'summary' => [], 'total' => null, 'error' => 'SPT did not answer just now. Try again in a minute.'];
        }
        if (($def['kind'] ?? null) === 'summary') {
            $data = is_array($json['data'] ?? null) && !array_is_list($json['data']) ? $json['data'] : $json;
            $summary = [];
            foreach ($data as $k => $v) if (is_scalar($v) && count($summary) < 24) $summary[(string) $k] = $v;
            return ['ok' => true, 'rows' => [], 'summary' => $summary, 'total' => null, 'error' => null];
        }
        $list = match (true) {
            array_is_list($json) => $json,
            is_array($json['data'] ?? null) && array_is_list($json['data']) => $json['data'],
            is_array($json['data']['data'] ?? null) => $json['data']['data'],
            is_array($json['items'] ?? null) => $json['items'],
            default => [],
        };
        $total = $json['meta']['total'] ?? $json['total'] ?? $json['data']['total'] ?? null;
        $rows = [];
        foreach (array_slice($list, 0, 200) as $item) {
            if (!is_array($item)) continue;
            $row = [];
            foreach ($def['columns'] as $paths => $label) {
                $val = null;
                foreach (explode('|', $paths) as $p) { $v = Arr::get($item, $p); if (is_scalar($v) && $v !== '') { $val = $v; break; } if (is_array($v) && array_is_list($v)) { $val = count($v); break; } }
                $field = explode('|', $paths)[0];
                if ($val !== null && isset($def['mask'][$field])) $val = self::mask((string) $val, $def['mask'][$field]);
                $row[$label] = $val === null ? '' : mb_substr((string) $val, 0, 200);
            }
            $rows[] = $row;
        }
        return ['ok' => true, 'rows' => $rows, 'summary' => [], 'total' => is_numeric($total) ? (int) $total : null, 'error' => null];
    }

    public static function mask(string $value, string $type): string
    {
        if ($type === 'email' && str_contains($value, '@')) {
            [$user, $domain] = explode('@', $value, 2);
            return mb_substr($user, 0, 1).'***@'.$domain;
        }
        if ($type === 'phone') {
            $digits = preg_replace('/\D/', '', $value);
            return strlen($digits) > 3 ? '••• '.substr($digits, -3) : '•••';
        }
        return '•••';
    }
}
