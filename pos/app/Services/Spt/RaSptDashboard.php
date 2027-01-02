<?php

namespace App\Services\Spt;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * SPT Manchester's app admin inside the POS ("App dashboard"). Same menus, columns, filters and actions as SPT's own
 * admin (admin.sptmanchester.co.uk), read live from SPT's API, so the two always show the same data.
 *
 * Reads: GET only. Changes (order status, approvals, customer status/discount, ticket replies, push broadcast) go
 * through SPT's own API, are switched off unless RA_SPT_WRITES_ENABLED=true, and each one is written to the POS audit
 * log. The POS signs in to SPT with its own SPT admin account (from the server environment, never code or chat) and
 * reuses that session until it expires. Nothing secret is ever shown or logged.
 */
class RaSptDashboard
{
    private const ID = '/^[a-f0-9]{24}$/';

    /**
     * SPT's menu in SPT's order (walkthrough of 18 Dec 2026). Column spec: label => 'kind:path|path'.
     * kinds: text (default), date, money, bool (Active/Inactive), list, img, count, mask-email, mask-phone, short.
     */
    public const PAGES = [
        'dashboard' => ['group' => null, 'label' => 'Dashboard', 'kind' => 'summary'],
        'roles' => ['group' => 'User Management', 'label' => 'Roles', 'path' => '/roles', 'kind' => 'cards',
            'sub' => 'Create roles and control what each team member can access',
            'card' => ['title' => 'name', 'text' => 'description', 'badges' => ['bool:isActive', 'flag:isSystem:System', 'flag:isSuperAdmin:All permissions'], 'meta' => 'count:permissions:permissions']],
        'users' => ['group' => 'User Management', 'label' => 'Users', 'path' => '/admin', 'search' => ['username', 'email'],
            'columns' => ['Username' => 'username', 'Email' => 'mask-email:email', 'Role' => 'roleId.name|role', 'Department' => 'department', 'Status' => 'bool:isActive', 'Last login' => 'date:lastLogin'],
            'stats' => [['Total Users', null], ['Active Users', 'isActive=true'], ['Inactive', 'isActive=false']]],
        'brands' => ['group' => 'Device Management', 'label' => 'Brands', 'path' => '/brands', 'search' => ['name'],
            'columns' => ['Brand name' => 'name', 'Description' => 'short:description', 'Categories' => 'list:categories', 'Logo' => 'img:logo', 'Status' => 'bool:isActive'],
            'filters' => ['category' => ['label' => 'All Categories', 'path' => 'categories', 'options' => ['display' => 'Display', 'parts' => 'Parts']]],
            'stats' => [['Total Brands', null], ['Display Brands', 'categories~display'], ['Parts Brands', 'categories~parts']], 'crud' => 'brand', 'reorder' => ''],
        'devices' => ['group' => 'Device Management', 'label' => 'Devices', 'path' => '/devices', 'search' => ['name'],
            'columns' => ['Device name' => 'name', 'Brand' => 'brand.name|brand', 'Categories' => 'list:categories', 'Image' => 'img:image', 'Status' => 'bool:isActive'],
            'filters' => ['category' => ['label' => 'All Categories', 'path' => 'categories', 'options' => ['display' => 'Display', 'parts' => 'Parts']], 'brand' => ['label' => 'All Brands', 'path' => 'brand._id', 'label_path' => 'brand.name', 'dynamic' => true]],
            'stats' => [['Total Devices', null], ['Display Devices', 'categories~display'], ['Parts Devices', 'categories~parts']], 'crud' => 'device', 'reorder' => 'brand'],
        'models' => ['group' => 'Device Management', 'label' => 'Models', 'path' => '/models', 'search' => ['name'],
            'columns' => ['Model name' => 'name', 'Brand' => 'brand.name|brand', 'Device' => 'device.name|device', 'Categories' => 'list:categories', 'Release year' => 'releaseYear', 'Image' => 'img:image', 'Status' => 'bool:isActive'],
            'filters' => ['category' => ['label' => 'All Categories', 'path' => 'categories', 'options' => ['display' => 'Display', 'parts' => 'Parts']], 'brand' => ['label' => 'All Brands', 'path' => 'brand._id', 'label_path' => 'brand.name', 'dynamic' => true], 'device' => ['label' => 'All Devices', 'path' => 'device._id', 'label_path' => 'device.name', 'dynamic' => true, 'parent' => 'brand']],
            'stats' => [['Total Models', null], ['Display Models', 'categories~display'], ['Parts Models', 'categories~parts']], 'crud' => 'model', 'reorder' => 'device'],
        'products' => ['group' => 'Device Management', 'label' => 'Products', 'path' => '/products', 'search' => ['name', 'sku', 'model.name'],
            'columns' => ['Product' => 'name', 'SKU' => 'sku', 'Category' => 'category', 'Brand' => 'brand.name|brand', 'Device' => 'device.name|device', 'Model' => 'model.name|model', 'Stock' => 'stock'],
            'filters' => ['category' => ['label' => 'All Categories', 'path' => 'category', 'options' => ['display' => 'Display', 'parts' => 'Parts']], 'brand' => ['label' => 'All Brands', 'path' => 'brand._id', 'label_path' => 'brand.name', 'dynamic' => true], 'device' => ['label' => 'All Devices', 'path' => 'device._id', 'label_path' => 'device.name', 'dynamic' => true, 'parent' => 'brand'], 'model' => ['label' => 'All Models', 'path' => 'model._id', 'label_path' => 'model.name', 'dynamic' => true, 'parent' => 'device']],
            'stats' => [['Total Products', null], ['Display Products', 'category=display'], ['Parts Products', 'category=parts']], 'actions' => ['product'], 'crud' => 'product', 'reorder' => 'model'],
        'accessory-categories' => ['group' => 'Accessories Management', 'label' => 'Categories', 'path' => '/category', 'search' => ['name'],
            'columns' => ['Category' => 'name', 'Description' => 'short:description', 'Image' => 'img:image', 'Status' => 'bool:isActive'],
            'empty' => 'No Category Added Yet. Categories help organise accessories so customers can find them.', 'crud' => 'category'],
        'accessory-products' => ['group' => 'Accessories Management', 'label' => 'Accessory products', 'path' => '/accessory-product', 'search' => ['name', 'sku'],
            'columns' => ['Product' => 'name', 'SKU' => 'sku', 'Category' => 'categoryId.name|categoryId', 'Price' => 'money:price.basic|price', 'Stock' => 'stock', 'Status' => 'bool:isActive'],
            'empty' => 'No Product Added Yet. Add accessories in SPT to see them here.'],
        'price-lists' => ['group' => 'Pricing', 'label' => 'Price Lists', 'path' => '/price-lists', 'kind' => 'cards',
            'sub' => 'Customer pricing groups (Retail, Wholesale, VIP, etc.)',
            'card' => ['title' => 'name', 'text' => 'description', 'badges' => ['bool:isActive', 'flag:isDefaultForWebsite:Website default'], 'meta' => 'pct:discountPercentage']],
        'product-pricing' => ['group' => 'Pricing', 'label' => 'Product Pricing', 'path' => '/products/price-management', 'search' => ['name', 'sku'],
            'sub' => 'Prices per product, price list and channel (Web / App). A changed App price makes SPT send its "prices updated" notice to app users.',
            'columns' => ['Item' => 'name', 'SKU' => 'sku', 'Category' => 'category', 'Model' => 'model.name|model'], 'actions' => ['price']],
        'website-pricing' => ['group' => 'Pricing', 'label' => 'Website Pricing', 'path' => '/price-lists', 'kind' => 'cards',
            'sub' => 'Public retail prices on the website come from the default website price list.',
            'card' => ['title' => 'name', 'text' => 'description', 'badges' => ['flag:isDefaultForWebsite:Current website default'], 'meta' => 'pct:discountPercentage']],
        'app-content' => ['group' => 'App Settings', 'label' => 'App Content', 'path' => '/app-pages/manage', 'kind' => 'cards',
            'sub' => 'Mobile app content pages. Ticket conversations are in Support Tickets.',
            'card' => ['title' => 'title', 'text' => 'subtitle', 'badges' => ['bool:isActive', 'flag:showInMenu:In More menu', 'text:pageType'], 'meta' => 'text:slug']],
        'push-notifications' => ['group' => 'App Settings', 'label' => 'Push Notifications', 'path' => '/notifications/broadcast/history',
            'sub' => 'Send announcements to all verified users in the mobile app',
            'columns' => ['Title' => 'title', 'Message' => 'short:message', 'Recipients' => 'recipientCount', 'Sent by' => 'sentBy.username|sentBy.email|sentBy', 'Date' => 'date:createdAt']],
        'business-verification' => ['group' => 'Approvals', 'label' => 'Business Verification', 'path' => '/verification', 'search' => ['businessName', 'ownerName', 'email', 'contact'],
            'columns' => ['Business name' => 'businessName', 'Owner' => 'ownerName', 'Contact' => 'mask-email:email', 'Phone' => 'mask-phone:contact', 'Address' => 'address.town|address.postcode', 'Business type' => 'businessType', 'Requested on' => 'date:createdAt', 'Status' => 'status', 'Price list' => 'priceListId.name|priceListId'],
            'filters' => ['status' => ['label' => 'All Status', 'path' => 'status', 'options' => ['pending' => 'Pending', 'accepted' => 'Accepted']]],
            'stats' => [['Total Requests', null], ['Pending', 'status=pending'], ['Accepted', 'status=accepted']], 'actions' => ['verify']],
        'device-logins' => ['group' => 'Approvals', 'label' => 'New Device Logins', 'path' => '/device-login-requests', 'query' => ['status' => 'all'],
            'sub' => 'Review when customers try to sign in from a phone or tablet that is not yet trusted on their account.',
            'columns' => ['Customer' => 'userName', 'Email' => 'mask-email:email', 'Device' => 'devicePlatform', 'Requested' => 'date:createdAt', 'Expires' => 'date:expiresAt', 'Status' => 'status'],
            'filters' => ['status' => ['label' => 'All', 'path' => 'status', 'options' => ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'expired' => 'Expired']]],
            'stats' => [['Waiting for review', 'status=pending']], 'actions' => ['device']],
        'app-customers' => ['group' => null, 'label' => 'App Customers', 'path' => '/customers', 'server_pages' => true, 'search' => ['name', 'email', 'phone'],
            'sub' => 'Manage app users, discounts, and suspend or reactivate accounts',
            'columns' => ['Customer' => 'name', 'Email' => 'mask-email:email', 'Phone' => 'mask-phone:phone', 'Verification' => 'verificationStatus', 'Price list' => 'priceListId.name|priceListId', 'Discount' => 'discount', 'Account' => 'bool:isActive:Active:Suspended'],
            'filters' => ['verificationStatus' => ['label' => 'All verification statuses', 'path' => 'verificationStatus', 'options' => ['not_submitted' => 'Not submitted', 'pending' => 'Pending', 'approved' => 'Approved']],
                'accountStatus' => ['label' => 'All accounts', 'path' => 'isActive', 'options' => ['active' => 'Active only', 'suspended' => 'Suspended only']]],
            'actions' => ['customer']],
        'referrals' => ['group' => null, 'label' => 'Referral Program', 'path' => '/admin/referrals', 'server_pages' => true, 'search' => ['codeUsed'],
            'sub' => 'Rewards and referrals from the refer-a-friend system',
            'columns' => ['Referrer' => 'referrer.name|referrer', 'Friend' => 'referredUser.name|referredUser', 'Code' => 'codeUsed', 'Status' => 'status', 'Date' => 'date:createdAt'],
            'filters' => ['status' => ['label' => 'All Statuses', 'path' => 'status', 'options' => ['pending' => 'Pending', 'rewarded' => 'Rewarded', 'rejected' => 'Rejected']]],
            'empty' => 'No referrals yet. Customers get a code in the app to share with friends.'],
        'orders' => ['group' => null, 'label' => 'Orders', 'path' => '/orders', 'search' => ['orderId', 'user.name'],
            'columns' => ['Order ID' => 'orderId', 'Customer' => 'user.name', 'Date' => 'date:createdAt', 'Items' => 'count:items', 'Total' => 'money:total', 'Payment' => 'paymentStatus', 'Method' => 'paymentMethod', 'Status' => 'orderStatus'],
            'filters' => ['status' => ['label' => 'All Statuses', 'path' => 'orderStatus', 'options' => ['pending' => 'Pending', 'processing' => 'Processing', 'Shipped' => 'Shipped', 'Delivered' => 'Delivered', 'cancelled' => 'Cancelled']],
                'payment' => ['label' => 'All Payments', 'path' => 'paymentStatus', 'options' => ['pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed']],
                'method' => ['label' => 'All Methods', 'path' => 'paymentMethod', 'options' => ['card' => 'Card', 'apple_pay' => 'Apple Pay', 'google_pay' => 'Google Pay']]],
            'stats' => [['Total Orders', null], ['Paid', 'paymentStatus=paid'], ['Pending', 'orderStatus=pending'], ['Processing', 'orderStatus=processing'], ['Shipped', 'orderStatus=Shipped'], ['Delivered', 'orderStatus=Delivered'], ['Cancelled', 'orderStatus=cancelled']],
            'dates' => 'createdAt', 'actions' => ['order']],
        'delivery-types' => ['group' => null, 'label' => 'Delivery Types', 'path' => '/delivery-types/manage', 'kind' => 'cards',
            'sub' => 'Delivery options and fees shown to customers at checkout',
            'card' => ['title' => 'name', 'text' => 'description', 'badges' => ['bool:isActive'], 'meta' => 'money:fee']],
        'ads' => ['group' => null, 'label' => 'Ads Management', 'path' => '/ads', 'kind' => 'cards',
            'sub' => 'Only one ad can be active at a time. The active ad is shown in the app.',
            'card' => ['title' => 'title', 'image' => 'image', 'badges' => ['flag:isActive:ACTIVE'], 'meta' => 'text:linkType']],
        'support-tickets' => ['group' => null, 'label' => 'Support Tickets', 'path' => '/queries', 'server_pages' => true, 'search' => ['ticketNumber', 'subject', 'name'],
            'sub' => 'Customer support conversations',
            'columns' => ['Ticket' => 'ticketNumber', 'Customer' => 'name', 'Subject' => 'subject', 'Status' => 'status', 'Last updated' => 'date:lastMessageAt|updatedAt'],
            'filters' => ['status' => ['label' => 'All', 'path' => 'status', 'options' => ['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed']]],
            'stats' => [['Total Tickets', null], ['Needs Attention', 'unreadByAdmin=true']], 'actions' => ['ticket']],
    ];

    /** SPT's order statuses as its API expects them (mixed case is SPT's own). */
    public const ORDER_STATUSES = ['pending' => 'Pending', 'processing' => 'Processing', 'Shipped' => 'Shipped', 'Delivered' => 'Delivered', 'cancelled' => 'Cancelled'];
    public const TICKET_STATUSES = ['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];

    /** This request shows the practice copy (made-up records, RaSptSample) and never contacts SPT. Set for each request by the page. */
    private static bool $sample = false;

    /** Our own test shop's practice copy. A shop with the real dashboard never gets it. */
    public static function practice(int $shop): bool
    {
        return in_array($shop, array_map('intval', (array) config('ra_spt.sample_shop_ids', [])), true) && !in_array($shop, array_map('intval', (array) config('ra_spt.shop_ids', [])), true);
    }

    /** Does this shop have an old dashboard in its POS, real or for practice? */
    public static function opens(int $shop): bool
    {
        return self::practice($shop) || (self::enabled() && in_array($shop, array_map('intval', (array) config('ra_spt.shop_ids', [])), true));
    }

    public static function use(int $shop): bool
    {
        return self::$sample = self::practice($shop);
    }

    /** Has SPT's service the addresses to turn a waiting shop down, correct its details and delete its request? */
    public static function verifySteps(): bool
    {
        return self::$sample || (bool) config('ra_spt.verify_steps');
    }

    private const DETAILS = ['businessName' => 200, 'ownerName' => 200, 'email' => 200, 'contact' => 40, 'businessType' => 100];

    private static function details(array $in): ?array
    {
        $out = [];
        foreach (self::DETAILS as $k => $max) if (isset($in[$k])) { if (($v = mb_substr(trim((string) $in[$k]), 0, $max)) === '' || ($k === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL))) return null; $out[$k] = $v; }
        return $out ?: null;
    }

    public static function enabled(): bool
    {
        return (bool) config('ra_spt.enabled');
    }

    public static function writesEnabled(): bool
    {
        return self::$sample || (self::enabled() && (bool) config('ra_spt.writes_enabled'));
    }

    /** https address plus either a sign-in (email + password) or a fixed token. */
    public static function configured(): bool
    {
        if (self::$sample) return true;
        $url = (string) config('ra_spt.base_url');
        $auth = (string) config('ra_spt.token') !== '' || ((string) config('ra_spt.admin_email') !== '' && (string) config('ra_spt.admin_password') !== '');
        return str_starts_with(strtolower($url), 'https://') && filter_var($url, FILTER_VALIDATE_URL) && $auth;
    }

    public static function endpoint(string $page): ?string
    {
        $path = trim((string) ((self::$sample ? null : config('ra_spt.endpoints.'.$page)) ?? (self::PAGES[$page]['path'] ?? '')));
        // Relative paths only, so a setting can never send the session to another host.
        if ($path === '' || preg_match('#^[a-z][a-z0-9+.-]*:|^//|\.\.|\s#i', $path)) return null;
        return '/'.ltrim($path, '/');
    }

    public static function connected(string $page): bool
    {
        if (($page === 'dashboard')) return self::configured();
        return self::configured() && self::endpoint($page) !== null;
    }

    // ---- HTTP ---------------------------------------------------------------------------------------------------

    private function client(string $token)
    {
        return Http::baseUrl(rtrim((string) config('ra_spt.base_url'), '/'))->withToken($token)->acceptJson()
            ->timeout(max(2, (int) config('ra_spt.timeout', 8)))->withOptions(['allow_redirects' => false]);
    }

    /** SPT admin session for the POS: the fixed token if set, else sign in with the POS's own SPT account and keep the session (encrypted) until shortly before it expires. */
    private function token(bool $fresh = false): ?string
    {
        if ((string) config('ra_spt.token') !== '') return (string) config('ra_spt.token');
        if ($fresh) Cache::forget('ra_spt:session');
        $enc = Cache::get('ra_spt:session');
        if (is_string($enc)) {
            try { return Crypt::decryptString($enc); } catch (\Throwable) { Cache::forget('ra_spt:session'); }
        }
        $res = Http::baseUrl(rtrim((string) config('ra_spt.base_url'), '/'))->acceptJson()->timeout(max(2, (int) config('ra_spt.timeout', 8)))
            ->withOptions(['allow_redirects' => false])->post('/admin/login', ['email' => (string) config('ra_spt.admin_email'), 'password' => (string) config('ra_spt.admin_password')]);
        $token = $res->successful() ? $res->json('token') : null;
        if (!is_string($token) || $token === '') throw new \RuntimeException('sign-in '.$res->status());
        Cache::put('ra_spt:session', Crypt::encryptString($token), now()->addHours(20));
        return $token;
    }

    /** One call to SPT with the POS session; signs in again once if SPT says the session has expired. */
    public function call(string $method, string $path, array $data = [])
    {
        if (self::$sample) return RaSptSample::answer($method, $path, $data);
        $res = $this->client($this->token())->send($method, $path, $method === 'GET' ? ['query' => $data] : ['json' => $data]);
        if ($res->status() === 401 && (string) config('ra_spt.token') === '') {
            $res = $this->client($this->token(true))->send($method, $path, $method === 'GET' ? ['query' => $data] : ['json' => $data]);
        }
        return $res;
    }

    private static function version(): int
    {
        return (int) Cache::get('ra_spt:v', 1);
    }

    private function getJson(string $path, array $query = []): array
    {
        $key = 'ra_spt:'.(self::$sample ? 'sample:' : '').self::version().':'.md5($path.'?'.json_encode($query));
        return Cache::remember($key, max(0, (int) config('ra_spt.cache_seconds', 60)), function () use ($path, $query) {
            $res = $this->call('GET', $path, $query);
            if (!$res->successful()) throw new \RuntimeException('HTTP '.$res->status());
            $json = $res->json();
            if (!is_array($json)) throw new \RuntimeException('Not JSON');
            return $json;
        });
    }

    public static function listFrom(array $json): array
    {
        if (array_is_list($json)) return $json;
        foreach (['data', 'items', 'notifications', 'referrals', 'pages', 'deliveryTypes', 'results'] as $k) {
            if (is_array($json[$k] ?? null) && array_is_list($json[$k])) return $json[$k];
        }
        foreach (['data.data', 'data.items', 'data.referrals', 'data.pages', 'data.deliveryTypes'] as $k) {
            $v = Arr::get($json, $k);
            if (is_array($v) && array_is_list($v)) return $v;
        }
        return [];
    }

    // ---- Reading pages ------------------------------------------------------------------------------------------

    /**
     * One SPT page with SPT's own filters, search, stat cards and paging.
     * Returns ['ok', 'rows' (each: ['id', 'cells', 'raw']), 'stats', 'total', 'from', 'to', 'pages', 'options', 'error'].
     */
    public function fetch(string $page, array $in = []): array
    {
        $def = self::PAGES[$page] ?? null;
        $out = ['ok' => false, 'rows' => [], 'cards' => [], 'stats' => [], 'total' => 0, 'from' => 0, 'to' => 0, 'pages' => 1, 'options' => [], 'error' => null];
        if (!$def) return ['error' => 'Unknown page.'] + $out;
        if (!self::connected($page)) return $out;
        if ($page === 'dashboard') return $this->summary();

        $perPage = in_array((int) ($in['per_page'] ?? 10), [10, 25, 50, 100], true) ? (int) ($in['per_page'] ?? 10) : 10;
        $pageNo = max(1, min(10000, (int) ($in['page'] ?? 1)));
        $search = mb_substr(trim((string) ($in['q'] ?? '')), 0, 100);
        $filters = [];
        foreach ($def['filters'] ?? [] as $name => $f) {
            $v = (string) ($in[$name] ?? '');
            if ($v !== '' && (isset($f['options'][$v]) || !empty($f['dynamic']))) $filters[$name] = mb_substr($v, 0, 100);
        }
        try {
            $query = $def['query'] ?? [];
            if (!empty($def['server_pages'])) {
                $query += ['page' => $pageNo, 'limit' => $perPage] + ($search !== '' ? ['search' => $search] : []);
                foreach ($filters as $k => $v) $query[$k] = $v;
            }
            $json = $this->getJson(self::endpoint($page), $query);
            // Lists we page ourselves must be complete: SPT may still send them 100 at a time (live /models does).
            if (empty($def['server_pages'])) $json = $this->restOf($json, fn ($q) => $this->getJson(self::endpoint($page), $q + $query));
        } catch (\Throwable $e) {
            Log::warning('SPT dashboard read failed', ['page' => $page, 'reason' => mb_substr($e->getMessage(), 0, 60)]);
            return ['error' => 'SPT did not answer just now. Try again in a minute.'] + $out;
        }
        $list = array_values(array_filter(self::listFrom($json), 'is_array'));

        // Dynamic filter choices (brands, devices, models) come from the data itself.
        // A filter with a parent (device under brand, model under device) only offers choices inside the chosen parent.
        foreach ($def['filters'] ?? [] as $name => $f) {
            if (isset($f['options'])) { $out['options'][$name] = $f['options']; continue; }
            $pool = $list;
            for ($par = $f['parent'] ?? null; $par !== null; $par = $def['filters'][$par]['parent'] ?? null) {
                if (isset($filters[$par])) $pool = array_filter($pool, fn ($r) => self::matches(Arr::get($r, $def['filters'][$par]['path']), $filters[$par]));
            }
            $opts = [];
            foreach ($pool as $r) {
                $v = Arr::get($r, $f['path']);
                $l = Arr::get($r, $f['label_path'] ?? $f['path']);
                if (is_string($v) && $v !== '' && is_scalar($l) && (string) $l !== '') $opts[$v] = (string) $l;
            }
            asort($opts, SORT_NATURAL | SORT_FLAG_CASE);
            $out['options'][$name] = $opts;
            // A child choice that no longer fits its parent is dropped.
            if (isset($filters[$name]) && !isset($opts[$filters[$name]])) unset($filters[$name]);
        }
        if (empty($def['server_pages'])) {
            if ($search !== '') {
                $needle = mb_strtolower($search);
                if (!empty($in['by_words'])) [$list, $out['loose']] = self::byWords($list, array_merge($def['search'] ?? ['name'], ['name', 'brand.name', 'device.name', 'model.name', 'category']), $search);
                else $list = array_values(array_filter($list, function ($r) use ($def, $needle) {
                    foreach ($def['search'] ?? ['name'] as $p) { $v = Arr::get($r, $p); if (is_scalar($v) && str_contains(mb_strtolower((string) $v), $needle)) return true; }
                    return false;
                }));
            }
            foreach ($filters as $name => $v) {
                $path = $def['filters'][$name]['path'];
                $list = array_values(array_filter($list, fn ($r) => self::matches(Arr::get($r, $path), $v)));
            }
            if (!empty($def['dates'])) {
                foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
                    $d = (string) ($in[$k] ?? '');
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) continue;
                    $list = array_values(array_filter($list, function ($r) use ($def, $d, $op) {
                        $v = substr((string) Arr::get($r, $def['dates']), 0, 10);
                        return $v !== '' && ($op === '>=' ? $v >= $d : $v <= $d);
                    }));
                }
            }
        }
        foreach ($def['stats'] ?? [] as [$label, $rule]) $out['stats'][$label] = self::countWhere($list, $rule, $json);

        // Drag-and-drop order, as in SPT: brands always; devices once a brand is chosen; models once a device is chosen;
        // products once a model is chosen. Not while searching or filtering by category. The whole group is then shown.
        $out['reorder'] = null;
        if (array_key_exists('reorder', $def) && $search === '' && !isset($filters['category'])) {
            $by = $def['reorder'];
            $group = $by === '' ? '' : ($filters[$by] ?? null);
            if ($group !== null && preg_match('/^([a-f0-9]{24})?$/', $group)) {
                usort($list, fn ($a, $b) => ((int) ($a['order'] ?? 0)) <=> ((int) ($b['order'] ?? 0)));
                $out['reorder'] = ['by' => $by, 'group' => $group];
                $perPage = max($perPage, count($list));
                $pageNo = 1;
            } elseif ($group === null) {
                // No parent chosen: rows are grouped by parent (as SPT lists them) and each row can be dragged within
                // its own parent. Paging stays; the save merges the page's rows into the parent's full order.
                usort($list, fn ($a, $b) => [mb_strtolower((string) Arr::get($a, $by.'.name', '')), (string) self::refId($a[$by] ?? null), (int) ($a['order'] ?? 0)]
                    <=> [mb_strtolower((string) Arr::get($b, $by.'.name', '')), (string) self::refId($b[$by] ?? null), (int) ($b['order'] ?? 0)]);
                $out['reorder'] = ['by' => $by, 'group' => '*'];
            }
        }
        $out['hint'] = array_key_exists('reorder', $def) && $out['reorder'] === null
            ? ($search !== '' || isset($filters['category']) ? 'Drag and drop is off while searching or filtering by category. Clear them to reorder.'
                : ['brand' => 'Choose a brand to reorder its devices.', 'device' => 'Choose a device to reorder its models.', 'model' => 'Choose a model to reorder its products.'][$def['reorder']] ?? null)
            : null;
        $out['filters'] = $filters;

        $total = !empty($def['server_pages']) ? (int) (Arr::get($json, 'pagination.total') ?? Arr::get($json, 'data.pagination.total') ?? count($list)) : count($list);
        $slice = !empty($def['server_pages']) ? $list : array_slice($list, ($pageNo - 1) * $perPage, $perPage);
        if (($def['kind'] ?? 'list') === 'cards') { $slice = $list; $total = count($list); }
        $rows = [];
        foreach ($slice as $item) {
            $id = is_string($item['_id'] ?? null) && preg_match(self::ID, $item['_id']) ? $item['_id'] : null;
            $cells = [];
            foreach ($def['columns'] ?? [] as $label => $spec) $cells[$label] = self::cell($item, $spec);
            $row = ['id' => $id, 'cells' => $cells, 'raw' => self::safeRaw($item)];
            if (!empty($def['card'])) {
                $c = $def['card'];
                $row['card'] = ['title' => self::cell($item, $c['title']), 'text' => isset($c['text']) ? self::cell($item, 'short:'.$c['text']) : '',
                    'image' => isset($c['image']) ? self::cell($item, 'img:'.$c['image']) : '', 'meta' => isset($c['meta']) ? self::cell($item, $c['meta']) : '',
                    'badges' => array_values(array_filter(array_map(fn ($b) => self::cell($item, $b), $c['badges'] ?? []), fn ($v) => $v !== ''))];
            }
            $rows[] = $row;
        }
        if ($page === 'product-pricing') [$rows, $out['priceLists'], $out['pricesMissing']] = $this->withPrices($rows);
        $out['rows'] = $rows;
        $out['total'] = $total;
        $out['pages'] = max(1, (int) ceil($total / $perPage));
        $out['from'] = $total ? ($pageNo - 1) * $perPage + 1 : 0;
        $out['to'] = min($total, ($pageNo - 1) * $perPage + count($slice));
        $out['ok'] = true;
        return $out;
    }

    /** One part has several names in the trade. */
    private const SAME = ['screen' => ['screen', 'lcd', 'oled', 'display', 'incell', 'amoled', 'tft', 'assembly'], 'battery' => ['battery', 'batt'], 'port' => ['port', 'flex', 'charging', 'dock'], 'back' => ['back', 'rear', 'housing'], 'camera' => ['camera', 'lens']];
    private const SAME_AS = ['lcd' => 'screen', 'lcds' => 'screen', 'display' => 'screen', 'batteries' => 'battery', 'batt' => 'battery', 'charging' => 'port', 'rear' => 'back'];
    private const MAKERS = ['samsung', 'apple', 'galaxy', 'google', 'huawei', 'xiaomi', 'iphone', 'oneplus', 'motorola'];
    private const KINDS = ['pro', 'max', 'plus', 'ultra', 'mini', 'fe', 'lite', 'fold', 'flip', 'note', 'edge', 'se', 'air', 'neo'];

    /** Lower case words, with "S21Ultra" and "S21+" taken apart, and without "14 days", which is a return time and not a model. @return list<string> */
    public static function words(string $t): array
    {
        $t = preg_replace(['/\b\d+\s*days?\b/i', '/\+/', '/(\d)(ultra|plus|pro|max|mini|fe|lite)\b/i', '/\b(pro)(max)\b/i'], [' ', ' plus ', '$1 $2', '$1 $2'], mb_strtolower($t)) ?? '';
        return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', $t) ?: [], fn ($w) => $w !== ''));
    }

    /**
     * Finds records the way people say them: "s21 ultra screen" finds "Samsung Galaxy S21 Ultra OLED", and "iPhone 14" leaves the
     * 14 Pro out when there is a plain 14. @return array{0: list<array>, 1: bool} the matches, and whether words had to be left out
     */
    public static function byWords(array $list, array $paths, string $q): array
    {
        $ask = array_values(array_unique(array_diff(self::words($q), ['the', 'a', 'an', 'for', 'of', 'on', 'my', 'our', 'in', 'app', 'price', 'prices', 'part', 'parts', 'please', 'and', 'website', 'web', 'customer', 'shop'])));
        if (!$ask) return [$list, false];
        $of = array_map(fn ($r) => array_flip(self::words(implode(' ', array_map(fn ($p) => is_scalar($v = Arr::get($r, $p)) ? (string) $v : '', array_unique($paths))))), $list);
        $has = function (array $words, string $w): bool {
            $k = self::SAME_AS[$w] ?? $w;
            foreach (self::SAME[$k] ?? [$k] as $x) if (isset($words[$x])) return true;
            if (isset($words[$w]) || isset($words[rtrim($w, 's')]) || isset($words[$w.'s'])) return true;
            if (mb_strlen($w) > 3 && !is_numeric($w)) foreach ($words as $x => $_) if (str_starts_with((string) $x, $w)) return true;
            return false;
        };
        $fit = function (array $need) use ($list, $of, $has): array {
            $hit = [];
            foreach ($list as $k => $r) { foreach ($need as $w) if (!$has($of[$k], $w)) continue 2; $hit[$k] = $r; }
            // Another model of the same family only when nothing fits exactly.
            $plain = array_filter($hit, fn ($k) => !array_filter(self::KINDS, fn ($x) => isset($of[$k][$x]) && !in_array($x, $need, true)), ARRAY_FILTER_USE_KEY);
            return array_values($plain ?: $hit);
        };
        $model = array_values(array_filter($ask, fn ($w) => preg_match('/\d/', $w) || in_array($w, self::KINDS, true)));
        foreach ([[$ask, false], [array_values(array_diff($ask, self::MAKERS)), false], [array_map(fn ($w) => in_array($w, ['oled', 'incell', 'amoled'], true) ? 'screen' : $w, array_values(array_diff($ask, self::MAKERS))), true], [$model ? [...array_values(array_intersect($ask, self::MAKERS)), ...$model] : [], true], [$model, true]] as [$need, $loose]) if ($need && $hit = $fit($need)) return [$hit, $loose];
        return [[], false];
    }

    /**
     * Read-only health check for one page, for the operator check (ra:spt-check): the HTTP status SPT gave and the
     * field names of the first record. Never returns values, so nothing about a customer can be printed.
     */
    public function probe(string $page): array
    {
        $path = $page === 'dashboard' ? '/orders' : self::endpoint($page);
        if (!self::configured() || $path === null) return ['status' => 'not set up', 'keys' => []];
        try {
            $res = $this->call('GET', $path, self::PAGES[$page]['query'] ?? (!empty(self::PAGES[$page]['server_pages']) ? ['page' => 1, 'limit' => 1] : []));
        } catch (\Throwable $e) {
            return ['status' => preg_match('/^sign-in \d+$/', $e->getMessage()) ? $e->getMessage() : 'no answer', 'keys' => []];
        }
        $json = $res->json();
        $first = is_array($json) ? (self::listFrom($json)[0] ?? null) : null;
        $keys = [];
        if (is_array($first)) {
            foreach ($first as $k => $v) {
                $keys[] = is_array($v) && !array_is_list($v) ? $k.'{'.implode(',', array_slice(array_map('strval', array_keys($v)), 0, 12)).'}' : (string) $k;
            }
        }
        $top = is_array($json) && !array_is_list($json) ? array_map('strval', array_keys($json)) : [];
        return ['status' => (string) $res->status(), 'keys' => array_slice($keys, 0, 40), 'top' => array_slice($top, 0, 12)];
    }

    /** Every record of one SPT list (pages through /customers-style lists), for the copy into the POS. Throws when SPT does not answer. */
    public function all(string $path, bool $paged = false): array
    {
        if (!self::configured()) throw new \RuntimeException('not configured');
        if (!$paged) return array_values(array_filter(self::listFrom($this->getJson($path)), 'is_array'));
        $out = [];
        for ($page = 1; $page <= 200; $page++) {
            $json = $this->getJson($path, ['page' => $page, 'limit' => 100]);
            $list = array_values(array_filter(self::listFrom($json), 'is_array'));
            $out = array_merge($out, $list);
            $pages = (int) (Arr::get($json, 'pagination.pages') ?? Arr::get($json, 'pagination.totalPages') ?? 0);
            if (count($list) < 100 || ($pages && $page >= $pages)) break;
        }
        return $out;
    }

    /** Every record of one of the pages as SPT sent it, from the same short cache as the pages. Throws when SPT does not answer. */
    public function records(string $page): array
    {
        $query = self::PAGES[$page]['query'] ?? [];
        $first = !empty(self::PAGES[$page]['server_pages']) ? $query + ['page' => 1, 'limit' => 100] : $query;
        $json = $this->restOf($this->getJson((string) self::endpoint($page), $first), fn ($q) => $this->getJson((string) self::endpoint($page), $q + $query));
        return array_values(array_filter(self::listFrom($json), 'is_array'));
    }

    /** SPT's set prices, from the same short cache. */
    public function prices(): array
    {
        return self::priceMap(self::listFrom($this->getJson('/product-prices')));
    }

    /** Steps that reach customers or can't be undone in SPT: the person must say yes to them first. */
    public static function needsConfirm(string $action, array $in): bool
    {
        return ($action === 'order-status' && ($in['status'] ?? '') === 'cancelled') || $action === 'broadcast'
            || ($action === 'customer-status' && ($in['active'] ?? '') === '0') || $action === 'device-reject'
            || ($action === 'price-set' && ($in['channel'] ?? '') === 'app'); // SPT tells app users when App prices change
    }

    /** All set prices: SPT product id => [price list id => ['web' => £, 'app' => £]]. */
    public function allPrices(): array
    {
        return self::priceMap(self::listFrom($this->getJson('/product-prices')));
    }

    /** SPT's set prices for one item: [priceListId][web|app] => price. */
    public static function priceMap(array $all): array
    {
        $map = [];
        foreach ($all as $p) {
            if (!is_array($p)) continue;
            $item = $p['itemId'] ?? null; $item = is_array($item) ? ($item['_id'] ?? null) : $item;
            $list = $p['priceList'] ?? $p['priceListId'] ?? null; $list = is_array($list) ? ($list['_id'] ?? null) : $list;
            if (!is_string($item) || !is_string($list) || !in_array($p['channel'] ?? '', ['web', 'app'], true) || !is_numeric($p['price'] ?? null)) continue;
            if (($p['itemType'] ?? 'Product') !== 'Product') continue;
            $map[$item][$list][$p['channel']] = (float) $p['price'];
        }
        return $map;
    }

    /** Adds one column per price list ("Web £x · App £y") and the raw prices for editing. */
    private function withPrices(array $rows): array
    {
        $lists = $this->priceLists();
        try { $map = self::priceMap(self::listFrom($this->getJson('/product-prices'))); $missing = false; }
        catch (\Throwable $e) { Log::warning('SPT dashboard read failed', ['page' => 'product-prices', 'reason' => mb_substr($e->getMessage(), 0, 60)]); $map = []; $missing = true; }
        foreach ($rows as &$row) {
            $row['prices'] = $row['id'] ? ($map[$row['id']] ?? []) : [];
            foreach ($lists as $lid => $lname) {
                $p = $row['prices'][$lid] ?? [];
                $row['cells'][$lname] = $missing ? '' : implode(' · ', array_filter([isset($p['web']) ? 'Web £'.number_format($p['web'], 2) : '', isset($p['app']) ? 'App £'.number_format($p['app'], 2) : '']));
            }
        }
        return [$rows, $lists, $missing];
    }

    /**
     * When SPT answers with only the first page of a list (a "pagination" block with more pages or a bigger total),
     * fetch the remaining pages and return one complete list. Other answers come back unchanged.
     */
    private function restOf(array $json, callable $get): array
    {
        $p = Arr::get($json, 'pagination') ?? Arr::get($json, 'data.pagination');
        $list = self::listFrom($json);
        if (!is_array($p) || !$list) return $json;
        $total = (int) ($p['total'] ?? 0);
        $pages = (int) ($p['pages'] ?? $p['totalPages'] ?? 0);
        if ($pages <= 1 && $total <= count($list)) return $json;
        $size = max(1, count($list));
        $all = $list;
        for ($n = 2; $n <= 200 && ($pages ? $n <= $pages : count($all) < $total); $n++) {
            $more = $get(['page' => $n, 'limit' => $size]);
            $rows = is_array($more) ? self::listFrom($more) : [];
            if (!$rows) break;
            $all = array_merge($all, $rows);
            if (count($rows) < $size) break;
        }
        // Keep SPT's total for the stat cards; the rows are now complete.
        $seen = [];
        $all = array_values(array_filter($all, function ($r) use (&$seen) {
            $id = is_array($r) ? ($r['_id'] ?? null) : null;
            if (!is_string($id)) return is_array($r);
            if (isset($seen[$id])) return false;
            return $seen[$id] = true;
        }));
        return ['data' => $all, 'pagination' => ['total' => max($total, count($all))]];
    }

    /** Ids of a brand list, or of one parent's devices / models / products, in SPT's current order (no cache). */
    private function groupOrder(string $base, string $kind, ?string $group): ?array
    {
        $json = $this->fresh($base);
        if ($json === null) return null;
        $json = $this->restOf($json, function ($q) use ($base) {
            $res = $this->call('GET', $base, $q);
            return $res->successful() && is_array($res->json()) ? $res->json() : null;
        });
        $by = ['brand' => null, 'device' => 'brand', 'model' => 'device', 'product' => 'model'][$kind] ?? null;
        $rows = array_values(array_filter(self::listFrom($json), fn ($r) => is_array($r) && is_string($r['_id'] ?? null)
            && ($by === null || self::refId($r[$by] ?? null) === $group)));
        usort($rows, fn ($a, $b) => ((int) ($a['order'] ?? 0)) <=> ((int) ($b['order'] ?? 0)));
        return array_map(fn ($r) => $r['_id'], $rows);
    }

    /** Fresh copy straight from SPT (no cache), for the "changed since you opened it" check before a write. */
    public function fresh(string $path): ?array
    {
        $res = $this->call('GET', $path);
        return $res->successful() && is_array($res->json()) ? $res->json() : null;
    }

    /** Ids of what waits for the shop, by kind. A list SPT did not send is left out, so nothing is counted from a failed answer. */
    public function waiting(int $shop): array
    {
        $before = self::$sample; self::use($shop); $out = [];
        $of = ['approval' => ['/verification', [], fn ($x) => ($x['status'] ?? '') === 'pending'], 'device' => ['/device-login-requests', ['status' => 'pending'], fn ($x) => ($x['status'] ?? 'pending') === 'pending' && (!is_string($x['expiresAt'] ?? null) || !($t = strtotime($x['expiresAt'])) || $t > now()->getTimestamp())],
            'order' => ['/orders', [], fn ($x) => ($x['orderStatus'] ?? '') === 'pending' && ($x['paymentStatus'] ?? '') !== 'failed'], 'ticket' => ['/queries', [], fn ($x) => !empty($x['unreadByAdmin']) && ($x['status'] ?? '') !== 'closed']];
        foreach ($of as $kind => [$path, $query, $is]) {
            try { $out[$kind] = array_values(array_filter(array_map(fn ($x) => is_array($x) && $is($x) && is_string($x['_id'] ?? null) ? $x['_id'] : null, self::listFrom($this->getJson($path, $query))))); }
            catch (\Throwable $e) { Log::warning('SPT dashboard read failed', ['page' => "waiting $kind", 'reason' => mb_substr($e->getMessage(), 0, 60)]); }
        }
        self::$sample = $before;
        return $out;
    }

    /** SPT's dashboard, worked out from SPT's real orders, customers, approvals and tickets (SPT's own cards are placeholders). */
    private function summary(): array
    {
        $out = ['ok' => false, 'rows' => [], 'cards' => [], 'stats' => [], 'total' => 0, 'from' => 0, 'to' => 0, 'pages' => 1, 'options' => [], 'error' => null];
        try {
            $orders = array_values(array_filter(self::listFrom($this->getJson('/orders')), 'is_array'));
            $verifications = array_values(array_filter(self::listFrom($this->getJson('/verification')), 'is_array'));
            $logins = array_values(array_filter(self::listFrom($this->getJson('/device-login-requests', ['status' => 'pending'])), 'is_array'));
            $customers = $this->getJson('/customers', ['page' => 1, 'limit' => 1]);
        } catch (\Throwable $e) {
            Log::warning('SPT dashboard read failed', ['page' => 'dashboard', 'reason' => mb_substr($e->getMessage(), 0, 60)]);
            return ['error' => 'SPT did not answer just now. Try again in a minute.'] + $out;
        }
        $paid = array_filter($orders, fn ($o) => ($o['paymentStatus'] ?? '') === 'paid');
        $out['stats'] = [
            'Revenue (paid)' => '£'.number_format(array_sum(array_map(fn ($o) => (float) ($o['total'] ?? 0), $paid)), 2),
            'Total Orders' => count($orders),
            'Paid Orders' => count($paid),
            'App Customers' => (int) (Arr::get($customers, 'pagination.total') ?? count(self::listFrom($customers))),
            'Business approvals waiting' => count(array_filter($verifications, fn ($v) => ($v['status'] ?? '') === 'pending')),
            'Device logins waiting' => count($logins),
        ];
        foreach (array_slice($orders, 0, 8) as $o) {
            $out['rows'][] = ['id' => null, 'raw' => [], 'cells' => ['Order ID' => self::cell($o, 'orderId'), 'Customer' => self::cell($o, 'user.name'), 'Date' => self::cell($o, 'date:createdAt'),
                'Amount' => self::cell($o, 'money:total'), 'Payment' => self::cell($o, 'paymentStatus'), 'Status' => self::cell($o, 'orderStatus')]];
        }
        $out['ok'] = true;
        return $out;
    }

    /** One support ticket with its messages. */
    public function ticket(string $id): array
    {
        if (!preg_match(self::ID, $id) || !self::connected('support-tickets')) return ['ok' => false, 'ticket' => null, 'error' => null];
        try {
            $json = $this->getJson('/queries/'.$id);
        } catch (\Throwable $e) {
            Log::warning('SPT dashboard read failed', ['page' => 'ticket', 'reason' => mb_substr($e->getMessage(), 0, 60)]);
            return ['ok' => false, 'ticket' => null, 'error' => 'SPT did not answer just now. Try again in a minute.'];
        }
        $t = is_array($json['data'] ?? null) ? $json['data'] : $json;
        $messages = [];
        foreach (array_slice(is_array($t['messages'] ?? null) ? $t['messages'] : [], -100) as $m) {
            if (!is_array($m)) continue;
            $messages[] = ['from' => ($m['senderType'] ?? '') === 'admin' ? 'SPT' : 'Customer', 'body' => mb_substr((string) ($m['body'] ?? ''), 0, 4000), 'at' => self::cell($m, 'date:createdAt')];
        }
        return ['ok' => true, 'error' => null, 'ticket' => ['id' => $id, 'number' => self::cell($t, 'ticketNumber'), 'subject' => self::cell($t, 'subject'), 'customer' => self::cell($t, 'name'),
            'status' => (string) ($t['status'] ?? ''), 'first' => mb_substr((string) ($t['message'] ?? ''), 0, 4000), 'messages' => $messages]];
    }

    /** Price lists for the approval form. */
    public function priceLists(): array
    {
        try {
            return collect(self::listFrom($this->getJson('/price-lists')))->filter(fn ($p) => is_array($p) && preg_match(self::ID, (string) ($p['_id'] ?? '')))
                ->mapWithKeys(fn ($p) => [$p['_id'] => (string) ($p['name'] ?? 'Price list')])->all();
        } catch (\Throwable) {
            return [];
        }
    }

    // ---- Changes ------------------------------------------------------------------------------------------------

    /**
     * Sends one change to SPT. $action is one of the keys below; returns [ok, message]. Every attempt is audited
     * (action, SPT record id, outcome; no customer details). Never retried automatically, so nothing is sent twice.
     */
    /**
     * Every changed price of one product, over all price lists, Web and App. Only boxes that were changed are sent. All of them are
     * checked against SPT's prices of this moment first, so one that somebody changed meanwhile stops the lot before anything is sent.
     */
    public function setPrices(int $shopId, int $actorId, string $id, array $in, bool $told): array
    {
        if (!self::writesEnabled()) return [false, 'Changes from the POS are switched off.'];
        if (!preg_match(self::ID, $id)) return [false, 'That record was not found.'];
        $money = fn ($v) => is_string($v) && preg_match('/^\d{1,6}(\.\d{1,2})?$/', $v) && (float) $v <= 100000; $set = [];
        foreach ($in['price'] as $list => $row) foreach ((array) $row as $ch => $v) {
            $v = is_scalar($v) ? trim((string) $v) : ''; $was = $in['was'][$list][$ch] ?? ''; $was = is_scalar($was) ? (string) $was : '';
            if ($v === '' && $was === '') continue;
            if ($v === '') return [false, 'A price can be changed here, but not emptied. Nothing was saved.'];
            if (!preg_match(self::ID, (string) $list) || !in_array($ch, ['web', 'app'], true) || !$money($v) || ($was !== '' && !$money($was))) return [false, 'Please check the prices and try again. Nothing was saved.'];
            if ($was === '' || round((float) $v, 2) !== round((float) $was, 2)) $set[] = [(string) $list, $ch, round((float) $v, 2), $was === '' ? null : round((float) $was, 2)];
        }
        if (!$set) return [false, 'No price was changed.'];
        if (!$told && in_array('app', array_column($set, 1), true)) return [false, 'App users are told when an App price changes. Tick the box, then save again.'];
        $all = $this->fresh('/product-prices');
        if ($all === null) return [false, 'SPT did not send its current prices, so nothing was saved. Try again in a minute.'];
        $now = self::priceMap(self::listFrom($all))[$id] ?? [];
        foreach ($set as [$list, $ch, , $was]) { $cur = $now[$list][$ch] ?? null; if (($cur === null ? null : round($cur, 2)) !== $was) return [false, 'A price was changed in SPT after you opened the page. Nothing was saved: reload and try again.']; }
        $done = 0; $why = '';
        foreach ($set as [$list, $ch, $price, $was]) {
            try { $ok = $this->call('POST', '/product-prices/set', ['itemId' => $id, 'itemType' => 'Product', 'priceListId' => $list, 'channel' => $ch, 'price' => $price])->successful(); if (!$ok) $why = 'SPT did not accept the next one.'; }
            catch (\Throwable $e) { Log::warning('SPT dashboard change failed', ['action' => 'prices-set', 'reason' => mb_substr($e->getMessage(), 0, 60)]); $ok = false; $why = 'SPT stopped answering, so check the page before trying again.'; }
            if (Schema::hasTable('ra_audit_logs')) DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actorId, 'action' => 'spt.price-set', 'details' => json_encode(['spt_id' => $id, 'ok' => $ok, 'price_list' => $list, 'channel' => $ch, 'was' => $was, 'price' => $price]), 'created_at' => now(), 'updated_at' => now()]);
            if (!$ok) break;
            $done++;
        }
        Cache::forever('ra_spt:v', self::version() + 1); $n = count($set);

        return $done === $n ? [true, $n === 1 ? 'Saved in SPT.' : "All $n prices are saved in SPT."] : [false, "$done of $n prices were saved in SPT. $why"];
    }

    public function change(int $shopId, int $actorId, string $action, string $id, array $in): array
    {
        if (!self::writesEnabled()) return [false, 'Changes from the POS are switched off.'];
        if (preg_match('/^(brand|device|model|product|category)-(save|delete)$|^reorder$/', $action)) return $this->catalogue($shopId, $actorId, $action, $id, $in);
        if ($action !== 'broadcast' && !preg_match(self::ID, $id)) return [false, 'That record was not found.'];
        $int = fn ($v, $max) => is_string($v) && preg_match('/^\d{1,6}$/', $v) && (int) $v <= $max;
        $money = fn ($v) => is_string($v) && preg_match('/^\d{1,6}(\.\d{1,2})?$/', $v) && (float) $v <= 100000;
        $req = match ($action) {
            'product-edit' => $int($in['stock'] ?? null, 100000) && in_array($in['active'] ?? '', ['0', '1'], true) && is_string($in['version'] ?? null) && $in['version'] !== ''
                && mb_strlen(trim((string) ($in['name'] ?? ''))) >= 2 && trim((string) ($in['sku'] ?? '')) !== ''
                ? ['PUT', "/products/$id", ['stock' => (int) $in['stock'], 'isActive' => $in['active'] === '1', 'name' => mb_substr(trim((string) $in['name']), 0, 200), 'sku' => mb_substr(trim((string) $in['sku']), 0, 100)]] : null,
            'price-set' => preg_match(self::ID, (string) ($in['price_list_id'] ?? '')) && in_array($in['channel'] ?? '', ['web', 'app'], true) && $money($in['price'] ?? null)
                && (($in['was'] ?? '') === '' || $money($in['was']))
                ? ['POST', '/product-prices/set', ['itemId' => $id, 'itemType' => 'Product', 'priceListId' => $in['price_list_id'], 'channel' => $in['channel'], 'price' => round((float) $in['price'], 2)]] : null,
            'order-status' => isset(self::ORDER_STATUSES[$in['status'] ?? '']) && preg_match(self::ID, (string) ($in['user_id'] ?? ''))
                ? ['PUT', "/orders/$id/status", ['status' => $in['status'], 'userId' => $in['user_id']]] : null,
            'device-approve' => ['PUT', "/device-login-requests/$id/approve", []],
            'device-reject' => ['PUT', "/device-login-requests/$id/reject", ['reason' => mb_substr(trim((string) ($in['reason'] ?? '')), 0, 300)]],
            // Turning a shop down, correcting its details and taking its request away need addresses SPT's service did not have at first.
            'verify-reject' => self::verifySteps() ? ['PUT', "/verification/$id/reject", []] : null,
            'verify-delete' => self::verifySteps() ? ['DELETE', "/verification/$id", []] : null,
            'verify-edit' => self::verifySteps() && ($d = self::details($in)) ? ['PUT', "/verification/$id/details", $d] : null,
            'verify-approve' => preg_match(self::ID, (string) ($in['price_list_id'] ?? ''))
                ? ['POST', '/verification/approve', ['requestId' => $id, 'priceListId' => $in['price_list_id'], 'appPricingMode' => in_array($in['pricing_mode'] ?? '', ['default', 'business'], true) ? $in['pricing_mode'] : 'business']] : null,
            'customer-status' => in_array($in['active'] ?? '', ['0', '1'], true)
                ? ['PATCH', "/customers/$id/status", ['isActive' => $in['active'] === '1', 'reason' => mb_substr(trim((string) ($in['reason'] ?? '')), 0, 300)]] : null,
            'customer-discount' => in_array($in['type'] ?? '', ['none', 'percentage', 'fixed'], true) && is_numeric($in['value'] ?? '0') && (float) ($in['value'] ?? 0) >= 0 && (($in['type'] ?? '') !== 'percentage' || (float) $in['value'] <= 100)
                ? ['PATCH', "/customers/$id/discount", ['discountType' => $in['type'], 'discountValue' => round((float) ($in['value'] ?? 0), 2)]] : null,
            'ticket-reply' => trim((string) ($in['body'] ?? '')) !== '' ? ['POST', "/queries/$id/messages", ['body' => mb_substr(trim((string) $in['body']), 0, 4000)]] : null,
            'ticket-status' => isset(self::TICKET_STATUSES[$in['status'] ?? '']) ? ['PATCH', "/queries/$id/status", ['status' => $in['status']]] : null,
            'broadcast' => mb_strlen(trim((string) ($in['title'] ?? ''))) >= 3 && mb_strlen(trim((string) ($in['message'] ?? ''))) >= 10
                ? ['POST', '/notifications/broadcast', ['title' => mb_substr(trim((string) $in['title']), 0, 100), 'message' => mb_substr(trim((string) $in['message']), 0, 500)]] : null,
            default => null,
        };
        if ($req === null) return [false, 'Please check the details and try again.'];
        [$method, $path, $body] = $req;
        $ok = false;
        try {
            // Never overwrite a change someone made in SPT after this page was opened.
            if ($action === 'product-edit') {
                $now = $this->fresh("/products/$id");
                $cur = is_array($now['data'] ?? null) ? $now['data'] : $now;
                if (!is_array($cur) || ($cur['_id'] ?? null) !== $id) return [false, 'That product was not found in SPT.'];
                if ((string) ($cur['updatedAt'] ?? '') !== (string) $in['version']) return [false, 'This product was changed in SPT after you opened the page. Nothing was saved: reload and try again.'];
            }
            if ($action === 'price-set') {
                $all = $this->fresh('/product-prices');
                if ($all === null) return [false, 'SPT did not send its current prices, so nothing was saved. Try again in a minute.'];
                $cur = self::priceMap(self::listFrom($all))[$id][$in['price_list_id']][$in['channel']] ?? null;
                $was = ($in['was'] ?? '') === '' ? null : round((float) $in['was'], 2);
                if (($cur === null ? null : round($cur, 2)) !== $was) return [false, 'This price was changed in SPT after you opened the page. Nothing was saved: reload and try again.'];
            }
            $res = $this->call($method, $path, $body);
            $ok = $res->successful();
            $msg = $ok ? 'Saved in SPT.' : (in_array($res->status(), [400, 404, 409, 422], true) && is_string($res->json('message')) ? 'SPT said: '.mb_substr($res->json('message'), 0, 160) : 'SPT did not accept the change. Nothing was changed.');
        } catch (\Throwable $e) {
            Log::warning('SPT dashboard change failed', ['action' => $action, 'reason' => mb_substr($e->getMessage(), 0, 60)]);
            $msg = 'SPT did not answer, so the change may not have been made. Check the page before trying again.';
        }
        Cache::forever('ra_spt:v', self::version() + 1);
        if (Schema::hasTable('ra_audit_logs')) {
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actorId, 'action' => 'spt.'.$action,
                'details' => json_encode(['spt_id' => $action === 'broadcast' ? null : $id, 'ok' => $ok, 'status' => $in['status'] ?? null]
                    + ($action === 'product-edit' ? ['stock' => (int) $in['stock'], 'active' => $in['active'] === '1'] : [])
                    + ($action === 'price-set' ? ['price_list' => $in['price_list_id'], 'channel' => $in['channel'], 'was' => $in['was'] ?? null, 'price' => round((float) $in['price'], 2)] : [])), 'created_at' => now(), 'updated_at' => now()]);
        }
        return [$ok, $msg];
    }

    /** Choices for the add/edit forms: brands, devices (with brand) and models (with brand and device), in SPT's order. */
    public function refs(): array
    {
        $out = ['brands' => [], 'devices' => [], 'models' => []];
        foreach (['brands' => 'brands', 'devices' => 'devices', 'models' => 'models'] as $k => $page) {
            try { $list = self::listFrom($this->getJson((string) self::endpoint($page))); } catch (\Throwable) { continue; }
            usort($list, fn ($a, $b) => ((int) ($a['order'] ?? 0)) <=> ((int) ($b['order'] ?? 0)));
            foreach ($list as $r) {
                $id = is_array($r) ? self::refId($r['_id'] ?? null) : null;
                if ($id === null || !is_scalar($r['name'] ?? null)) continue;
                $out[$k][] = ['id' => $id, 'name' => mb_substr((string) $r['name'], 0, 200), 'brand' => self::refId($r['brand'] ?? null), 'device' => self::refId($r['device'] ?? null)];
            }
        }
        return $out;
    }

    /** Catalogue kinds: SPT path, the page they live on, and what deleting one also removes in SPT. */
    public const CATALOGUE = [
        'brand' => ['page' => 'brands', 'label' => 'brand', 'cascade' => 'all its devices, models and products'],
        'device' => ['page' => 'devices', 'label' => 'device', 'cascade' => 'all its models and products'],
        'model' => ['page' => 'models', 'label' => 'model', 'cascade' => 'all its products'],
        'product' => ['page' => 'products', 'label' => 'product', 'cascade' => null],
        'category' => ['page' => 'accessory-categories', 'label' => 'accessory category', 'cascade' => null],
    ];

    /**
     * Add, edit, delete and reorder SPT's brands, devices, models, products and accessory categories, the same calls
     * SPT admin makes. Deleting needs the record's exact name typed back. Adding a product makes SPT tell every app user
     * ("New product available"), so that needs a tick. Every attempt is audited.
     */
    private function catalogue(int $shopId, int $actorId, string $action, string $id, array $in): array
    {
        [$kind, $verb] = $action === 'reorder' ? [(string) ($in['kind'] ?? ''), 'reorder'] : explode('-', $action, 2);
        if (!isset(self::CATALOGUE[$kind])) return [false, 'Please check the details and try again.'];
        $base = self::endpoint(self::CATALOGUE[$kind]['page']);
        if ($base === null) return [false, 'That page is not connected.'];
        if ($id !== '' && !preg_match(self::ID, $id)) return [false, 'That record was not found.'];
        $str = fn ($k, $max) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        $ref = fn ($k) => is_string($in[$k] ?? null) && preg_match(self::ID, $in[$k]) ? $in[$k] : null;
        $url = function ($k) use ($str) { $v = $str($k, 500); return $v === '' || (str_starts_with(strtolower($v), 'https://') && filter_var($v, FILTER_VALIDATE_URL)) ? $v : false; };
        $req = null;
        $err = 'Please check the details and try again.';

        if ($verb === 'reorder') {
            $ids = array_values(array_unique(array_filter((array) ($in['ids'] ?? []), fn ($v) => is_string($v) && preg_match(self::ID, $v))));
            if (count($ids) < 2 || count($ids) > 2000 || count($ids) !== count((array) ($in['ids'] ?? []))) return [false, 'Nothing to reorder.'];
            $keys = ['brand' => null, 'device' => 'brandId', 'model' => 'deviceId', 'product' => 'modelId'];
            if (!array_key_exists($kind, $keys)) return [false, 'This list cannot be reordered.'];
            $groupKey = $keys[$kind];
            $g = $groupKey !== null ? $ref('group') : null;
            if ($groupKey !== null && $g === null) return [false, 'Choose the group first, then drag.'];
            // Merge the dragged rows into the group's full current order in SPT, so rows on other pages keep their places.
            $full = $this->groupOrder($base, $kind, $g);
            if ($full === null) return [false, 'SPT did not answer, so the order was not changed. Try again.'];
            if (array_diff($ids, $full)) return [false, 'The list changed in SPT. Reload the page and try again.'];
            $slots = array_keys(array_intersect($full, $ids));
            foreach ($slots as $i => $pos) $full[$pos] = $ids[$i];
            $body = ['orderedIds' => array_values($full)] + ($groupKey !== null ? [$groupKey => $g] : []);
            $req = ['POST', rtrim($base, '/').'/reorder', $body];
        } elseif ($verb === 'delete') {
            if ($id === '') return [false, 'That record was not found.'];
            $now = $this->fresh(rtrim($base, '/')."/$id");
            $cur = is_array($now['data'] ?? null) ? $now['data'] : $now;
            if (!is_array($cur) || ($cur['_id'] ?? null) !== $id) return [false, 'That '.self::CATALOGUE[$kind]['label'].' was not found in SPT.'];
            if (trim((string) ($in['confirm_name'] ?? '')) !== trim((string) ($cur['name'] ?? "\0"))) return [false, 'Type the exact name to confirm. Nothing was deleted.'];
            $req = ['DELETE', rtrim($base, '/')."/$id", []];
        } else {
            $name = $str('name', 200);
            $cats = array_values(array_intersect(['Display', 'Parts'], (array) ($in['categories'] ?? [])));
            $active = ($in['active'] ?? '1') !== '0';
            if (mb_strlen($name) < 2) return [false, 'Enter a name (at least 2 characters).'];
            $img = $url('image');
            if ($img === false) return [false, 'The image must be an https:// link.'];
            $body = match ($kind) {
                'brand' => $cats ? ['name' => $name, 'description' => $str('description', 1000), 'categories' => $cats, 'isActive' => $active] + ($img !== '' ? ['logo' => $img] : []) : null,
                'device' => $cats && $ref('brand') ? ['name' => $name, 'brand' => $ref('brand'), 'categories' => $cats, 'isActive' => $active] + ($img !== '' ? ['image' => $img] : []) : null,
                'model' => $cats && $ref('brand') && $ref('device') ? ['name' => $name, 'brand' => $ref('brand'), 'device' => $ref('device'), 'categories' => $cats, 'isActive' => $active]
                    + (preg_match('/^(19|20)\d\d$/', (string) ($in['release_year'] ?? '')) ? ['releaseYear' => (int) $in['release_year']] : []) + ($img !== '' ? ['image' => $img] : []) : null,
                'category' => ['name' => $name, 'description' => $str('description', 1000), 'isActive' => $active] + ($img !== '' ? ['image' => $img] : []),
                'product' => null,
                default => null,
            };
            if ($kind === 'product') {
                if ($id !== '') return [false, 'Use Edit on the product row.'];
                $model = $ref('model');
                $stock = (string) ($in['stock'] ?? '0');
                if ($model === null || !in_array($in['category'] ?? '', ['Display', 'Parts'], true) || !preg_match('/^\d{1,6}$/', $stock)) return [false, $err];
                if (($in['confirm'] ?? '') !== '1') return [false, 'Tick the box to confirm: SPT tells every app user about a new product.'];
                $m = $this->fresh(self::endpoint('models')."/$model");
                $m = is_array($m['data'] ?? null) ? $m['data'] : $m;
                $brand = self::refId($m['brand'] ?? null);
                $device = self::refId($m['device'] ?? null);
                if (!is_array($m) || $brand === null || $device === null) return [false, 'That model was not found in SPT.'];
                $body = ['name' => $name, 'description' => $str('description', 2000), 'brand' => $brand, 'device' => $device, 'model' => $model,
                    'category' => $in['category'], 'stock' => (int) $stock, 'isActive' => $active] + ($str('sku', 100) !== '' ? ['sku' => $str('sku', 100)] : []) + ($img !== '' ? ['images' => [$img]] : []);
            }
            if ($body === null) return [false, $kind === 'brand' || $kind === 'device' || $kind === 'model' ? 'Fill in the name, tick Display and/or Parts and pick the parent.' : $err];
            $req = $id === '' ? ['POST', $base, $body] : ['PUT', rtrim($base, '/')."/$id", $body];
        }

        [$method, $path, $body] = $req;
        $ok = false;
        try {
            $res = $this->call($method, $path, $body);
            $ok = $res->successful();
            $label = self::CATALOGUE[$kind]['label'];
            $msg = $ok ? match ($verb) { 'reorder' => 'New order saved in SPT.', 'delete' => ucfirst($label).' deleted in SPT.', default => $id === '' ? ucfirst($label).' added in SPT.' : 'Saved in SPT.' }
                : (in_array($res->status(), [400, 404, 409, 422], true) && is_string($res->json('message')) ? 'SPT said: '.mb_substr($res->json('message'), 0, 160) : 'SPT did not accept the change. Nothing was changed.');
            if ($ok && $verb === 'reorder') {
                // Check SPT really kept the new order before saying it is saved.
                Cache::forever('ra_spt:v', self::version() + 1);
                $now = $this->groupOrder($base, $kind, $g);
                if ($now !== null && $now !== $body['orderedIds']) {
                    $ok = false;
                    $msg = 'SPT answered but did not keep the new order. Nothing was changed.';
                }
            }
            if ($ok && $verb === 'delete' && Schema::hasTable('ra_switch_links')) {
                // The POS keeps its own copy; it just stops syncing with the deleted SPT record.
                DB::table('ra_switch_links')->where('ra_shop_id', $shopId)->where('source_system', RaSptImport::SOURCE)->where('source_id', $id)->delete();
                if (Schema::hasTable('ra_spt_sync_state')) DB::table('ra_spt_sync_state')->where('ra_shop_id', $shopId)->where('spt_id', $id)->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('SPT catalogue change failed', ['action' => $action, 'reason' => mb_substr($e->getMessage(), 0, 60)]);
            $msg = 'SPT did not answer, so the change may not have been made. Check the page before trying again.';
        }
        Cache::forever('ra_spt:v', self::version() + 1);
        if (Schema::hasTable('ra_audit_logs')) {
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $actorId, 'action' => 'spt.'.$kind.'-'.$verb,
                'details' => json_encode(['spt_id' => $id ?: null, 'ok' => $ok, 'status' => isset($res) ? $res->status() : null] + ($verb === 'reorder' ? ['count' => count($body['orderedIds'])] : [])), 'created_at' => now(), 'updated_at' => now()]);
        }
        return [$ok, $msg];
    }

    // ---- Formatting ---------------------------------------------------------------------------------------------

    private static function matches($value, string $want): bool
    {
        if (is_array($value)) return in_array(mb_strtolower($want), array_map(fn ($v) => mb_strtolower((string) $v), array_filter($value, 'is_scalar')), true);
        if (is_bool($value)) return in_array($want, $value ? ['true', 'active', '1'] : ['false', 'suspended', '0'], true);
        return mb_strtolower((string) $value) === mb_strtolower($want);
    }

    private static function countWhere(array $list, ?string $rule, array $json): int
    {
        if ($rule === null) return (int) (Arr::get($json, 'pagination.total') ?? count($list));
        if (str_contains($rule, '~')) { [$p, $v] = explode('~', $rule, 2); return count(array_filter($list, fn ($r) => self::matches(Arr::get($r, $p), $v))); }
        [$p, $v] = explode('=', $rule, 2);
        return count(array_filter($list, fn ($r) => self::matches(Arr::get($r, $p), $v)));
    }

    /** Fields the action forms need (ids, statuses), never contact details. */
    public static function safeRaw(array $item): array
    {
        return ['user_id' => is_string(Arr::get($item, 'user._id') ?? Arr::get($item, 'user')) ? (string) (Arr::get($item, 'user._id') ?? Arr::get($item, 'user')) : null,
            'orderStatus' => $item['orderStatus'] ?? null, 'status' => $item['status'] ?? null, 'isActive' => $item['isActive'] ?? null,
            'discountType' => $item['discountType'] ?? null, 'discountValue' => $item['discountValue'] ?? null,
            'stock' => is_numeric($item['stock'] ?? null) ? (int) $item['stock'] : null, 'updatedAt' => is_string($item['updatedAt'] ?? null) ? $item['updatedAt'] : null,
            'name' => is_scalar($item['name'] ?? null) ? mb_substr((string) $item['name'], 0, 200) : null, 'sku' => is_scalar($item['sku'] ?? null) ? mb_substr((string) $item['sku'], 0, 100) : null,
            // Catalogue edit forms (brands, devices, models, products, accessory categories).
            'description' => is_string($item['description'] ?? null) ? mb_substr($item['description'], 0, 1000) : null,
            'categories' => is_array($item['categories'] ?? null) ? array_values(array_filter($item['categories'], 'is_string')) : null,
            'category' => is_string($item['category'] ?? null) ? $item['category'] : null,
            'releaseYear' => is_numeric($item['releaseYear'] ?? null) ? (int) $item['releaseYear'] : null,
            'image' => is_string($item['image'] ?? $item['logo'] ?? null) ? (string) ($item['image'] ?? $item['logo']) : (is_string($item['images'][0] ?? null) ? $item['images'][0] : null),
            'brand' => self::refId($item['brand'] ?? null), 'device' => self::refId($item['device'] ?? null), 'model' => self::refId($item['model'] ?? null)];
    }

    private static function refId($v): ?string
    {
        $id = is_array($v) ? ($v['_id'] ?? null) : $v;
        return is_string($id) && preg_match(self::ID, $id) ? $id : null;
    }

    public static function cell(array $item, string $spec): string
    {
        [$kind, $paths] = str_contains($spec, ':') && preg_match('/^(date|money|bool|list|img|count|mask-email|mask-phone|short|text|pct|flag):/', $spec) ? explode(':', $spec, 2) : ['text', $spec];
        $extra = [];
        if (in_array($kind, ['bool', 'flag', 'count'], true) && str_contains($paths, ':')) { $parts = explode(':', $paths); $paths = array_shift($parts); $extra = $parts; }
        $val = null;
        foreach (explode('|', $paths) as $p) { $v = Arr::get($item, $p); if ($v !== null && $v !== '' && $v !== []) { $val = $v; break; } }
        if ($paths === 'discount') {
            $t = $item['discountType'] ?? 'none'; $d = (float) ($item['discountValue'] ?? 0);
            return $t === 'percentage' && $d > 0 ? rtrim(rtrim(number_format($d, 2), '0'), '.').'% off' : ($t === 'fixed' && $d > 0 ? '£'.number_format($d, 2).' off' : 'No discount');
        }
        return match ($kind) {
            'date' => is_string($val) && strtotime($val) ? Carbon::parse($val)->timezone('Europe/London')->format('j M Y, H:i') : '',
            'money' => is_numeric($val) ? '£'.number_format((float) $val, 2) : '',
            'pct' => is_numeric($val) && (float) $val > 0 ? rtrim(rtrim(number_format((float) $val, 2), '0'), '.').'% off' : '',
            'bool' => $val === null ? '' : ($val ? ($extra[0] ?? 'Active') : ($extra[1] ?? 'Inactive')),
            'flag' => $val ? ($extra[0] ?? 'Yes') : '',
            'list' => is_array($val) ? implode(', ', array_map(fn ($v) => ucfirst((string) $v), array_filter($val, 'is_scalar'))) : (is_scalar($val) ? (string) $val : ''),
            'count' => is_array($val) ? count($val).(isset($extra[0]) ? ' '.$extra[0] : '') : (is_numeric($val) ? (string) $val : ''),
            'img' => is_string($val) && str_starts_with($val, 'https://') ? $val : '',
            'mask-email', 'mask-phone' => is_scalar($val) && $val !== '' ? (config('ra_spt.mask_contacts', true) ? self::mask((string) $val, $kind === 'mask-email' ? 'email' : 'phone') : mb_substr((string) $val, 0, 120)) : '',
            'short' => is_scalar($val) ? mb_strimwidth((string) $val, 0, 90, '…') : '',
            default => is_scalar($val) ? mb_substr((string) $val, 0, 200) : (is_array($val) && is_scalar($val['name'] ?? null) ? mb_substr((string) $val['name'], 0, 200) : ''),
        };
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
