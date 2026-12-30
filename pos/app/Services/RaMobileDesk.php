<?php

namespace App\Services;

use App\Models\User;
use App\Services\Spt\RaSptDashboard;
use App\Support\RaShopFeatures;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the full phone app needs from the POS: the kind of shop and its layout, and the shop's Old dashboard in the shape the
 * approved screens use. Reads only; changes go through RaSptDashboard::change(). Contact details follow ra_spt.mask_contacts.
 */
final class RaMobileDesk
{
    /** Pages the app shows as a plain list. */
    public const LISTS = ['price-lists', 'website-pricing', 'accessory-products', 'products', 'delivery-types', 'referrals', 'brands', 'devices', 'models', 'accessory-categories', 'push-notifications', 'app-content', 'ads', 'users', 'roles'];
    private const LATEST = 100;
    private const ZONE = 'Europe/London';

    public function __construct(private RaSptDashboard $spt) {}

    public static function mayOpen(User $u): bool
    {
        return in_array($u->ra_role, ['owner', 'manager'], true);
    }

    /** The shop has a dashboard the phone may open: any with RA_MOBILE_FULL_APP_PRACTICE_ONLY off, only the practice copy while it is on, and a look-only shop's own. */
    public static function opens(int $shop): bool
    {
        return RaSptDashboard::opens($shop) && (!config('ra_mobile_staff.full_app_practice_only', true) || RaMobileStaff::lookOnly($shop) || RaSptDashboard::use($shop));
    }

    /** The kind of shop: what it does, who it sells to, whether it has its own dashboard, and the layout it chose. */
    public function setup(User $u): array
    {
        $shop = (int) $u->ra_shop_id;
        $on = RaShopFeatures::states($shop);
        $has = fn (string $f) => (bool) ($on[$f]['enabled'] ?? false);
        $dash = self::opens($shop) && self::mayOpen($u);
        $practice = $dash && RaSptDashboard::use($shop);
        // Look only: the steps stay on the screen so they can be clicked through; the server refuses the last tap (RaMobileStaff::authenticate).
        $look = $dash && RaMobileStaff::lookOnly($shop);
        return [
            'shop' => DB::table('ra_shops')->where('id', $shop)->value('name').($look ? ' (look only)' : ''),
            'person' => ['name' => $u->name, 'role' => $u->ra_role],
            'kind' => ['rep' => $has('retail-repairs'), 'phones' => $has('sell-devices'), 'parts' => $has('sell-parts'), 'acc' => $has('sell-accessories'),
                'to' => ['trade' => 'trade', 'both' => 'both'][DB::table('ra_shops')->where('id', $shop)->value('business_mode')] ?? 'public', 'dash' => $dash],
            'app' => RaAppWeb::setup($u) + ['look' => RaMobileStaff::lookOnly($shop)],
            'layout' => RaShopLayouts::enabled() ? RaShopLayouts::saved($shop) : 'standard',
            // A shop with its own real dashboard keeps it; one that only has the practice dashboard can show the phone trader's view.
            'trade' => $dash && !$practice ? null : \App\Services\Phones\TradeApp::setup($u),
            'desk' => $dash ? ['practice' => $practice, 'connected' => RaSptDashboard::configured(), 'changes' => $look || RaSptDashboard::writesEnabled()] : null,
        ];
    }

    // ---- the first page, orders and approvals -----------------------------------------------

    public function everything(int $shop): array
    {
        $lists = $this->lists();
        $orders = $this->spt->records('orders');
        usort($orders, fn ($a, $b) => strcmp((string) ($b['createdAt'] ?? ''), (string) ($a['createdAt'] ?? '')));
        $verify = $this->spt->records('business-verification');
        $logins = $this->spt->records('device-logins');
        $tickets = $this->spt->records('support-tickets');
        $newest = fn (array $l, string $f = 'createdAt') => collect($l)->sortByDesc(fn ($x) => (string) ($x[$f] ?? $x['createdAt'] ?? ''))->values();
        // Everything still waiting is always sent, however old; the rest is the latest hundred.
        $cut = fn ($l, string $f, string $st) => $l->filter(fn ($x, $i) => $i < self::LATEST || ($x[$f] ?? '') === $st)->values();
        return [
            'lists' => collect($lists)->map(fn ($n, $id) => ['id' => $id, 'n' => $n])->values()->all(),
            'orders' => $cut(collect($orders), 'orderStatus', 'pending')->map(fn ($o) => $this->order($o))->all(),
            'verify' => $cut($newest($verify), 'status', 'pending')->map(fn ($v) => $this->request($v, $lists))->all(),
            'logins' => $cut($newest($logins), 'status', 'pending')->map(fn ($l) => ['id' => self::id($l), 'n' => self::text($l, 'userName|user.name') ?: 'Customer', 'mail' => $this->contact($l, 'mask-email:email'),
                'dev' => ['ios' => 'iPhone or iPad', 'android' => 'Android phone', 'web' => 'Web browser'][mb_strtolower(self::text($l, 'devicePlatform'))] ?? (ucfirst(self::text($l, 'devicePlatform')) ?: 'New device'),
                'when' => self::when($l['createdAt'] ?? null), 'exp' => self::when($l['expiresAt'] ?? null), 'st' => ucfirst(mb_strtolower(self::text($l, 'status')))])->all(),
            'tickets' => $newest($tickets, 'lastMessageAt')->take(self::LATEST)->map(fn ($t) => ['key' => self::id($t), 'id' => self::text($t, 'ticketNumber'), 'n' => self::text($t, 'name'), 'subj' => self::text($t, 'subject'),
                'st' => self::ticketStatus($t), 'when' => self::when($t['lastMessageAt'] ?? $t['updatedAt'] ?? null), 'wait' => !empty($t['unreadByAdmin'])])->all(),
            'changes' => $this->changes($shop, $lists),
            'figures' => self::figures($orders, $verify),
            'best' => self::best($orders),
        ];
    }

    private function order(array $o): array
    {
        $items = array_values(array_filter((array) ($o['items'] ?? []), 'is_array'));
        $total = is_numeric($o['total'] ?? null) ? round((float) $o['total'], 2) : null;
        $lines = array_map(fn ($i) => ['n' => self::text($i, 'name|productId.name|product.name') ?: 'Item', 'q' => max(1, (int) ($i['quantity'] ?? 1)), 'p' => is_numeric($i['price'] ?? null) ? round((float) $i['price'], 2) : null], $items);
        // Delivery and discounts are whatever the total has beyond the lines, and only shown when every line has a price.
        $rest = $total !== null && $lines && !in_array(null, array_column($lines, 'p'), true) ? round($total - array_sum(array_map(fn ($l) => $l['q'] * $l['p'], $lines)), 2) : null;
        return ['key' => self::id($o), 'id' => self::text($o, 'orderId'), 'n' => self::text($o, 'user.name') ?: 'Customer', 'when' => self::when($o['createdAt'] ?? null),
            'st' => RaSptDashboard::ORDER_STATUSES[$o['orderStatus'] ?? ''] ?? ucfirst(self::text($o, 'orderStatus')), 'pay' => ucfirst(mb_strtolower(self::text($o, 'paymentStatus'))),
            'how' => ['card' => 'Card', 'apple_pay' => 'Apple Pay', 'google_pay' => 'Google Pay'][$o['paymentMethod'] ?? ''] ?? '', 'items' => $lines, 'rest' => $rest, 'total' => $total];
    }

    private function request(array $v, array $lists): array
    {
        $list = is_array($v['priceListId'] ?? null) ? ($v['priceListId']['_id'] ?? '') : ($v['priceListId'] ?? '');
        $street = array_filter(array_map(fn ($k) => self::text($v, "address.$k"), ['line1', 'town', 'postcode']));
        return ['id' => self::id($v), 'n' => self::text($v, 'businessName'), 'own' => self::text($v, 'ownerName'), 'mail' => $this->contact($v, 'mask-email:email'), 'ph' => $this->contact($v, 'mask-phone:contact'),
            'ad' => $street ? implode(', ', $street) : (is_string($v['address'] ?? null) ? mb_substr($v['address'], 0, 200) : ''), 'type' => self::text($v, 'businessType'), 'when' => self::when($v['createdAt'] ?? null),
            'st' => ucfirst(mb_strtolower(self::text($v, 'status'))), 'list' => is_string($list) && isset($lists[$list]) ? $list : ''];
    }

    /** The customer an order belongs to, for the status change. Null when the order is not there. */
    public function buyer(string $order): ?string
    {
        foreach ($this->spt->records('orders') as $o) if (self::id($o) === $order) {
            $u = is_array($o['user'] ?? null) ? ($o['user']['_id'] ?? null) : ($o['user'] ?? null);
            return is_string($u) ? $u : null;
        }
        return null;
    }

    public function people(string $q, string $show, int $page): array
    {
        $filter = $show === 'suspended' ? ['accountStatus' => 'suspended'] : ($show !== '' ? ['verificationStatus' => $show] : []);
        $r = $this->spt->fetch('app-customers', ['q' => $q, 'page' => $page, 'per_page' => 50] + $filter);
        if (!$r['ok']) throw new \RuntimeException('app-customers');
        return ['total' => $r['total'], 'pages' => $r['pages'], 'people' => array_map(fn ($x) => ['id' => $x['id'], 'n' => $x['cells']['Customer'], 'mail' => $x['cells']['Email'], 'ph' => $x['cells']['Phone'],
            'ver' => ['approved' => 'Approved', 'pending' => 'Pending'][$x['cells']['Verification']] ?? 'Not submitted', 'list' => preg_match('/^[a-f0-9]{24}$/', $x['cells']['Price list']) ? '' : $x['cells']['Price list'],
            'off' => $x['cells']['Discount'] === 'No discount' ? '' : $x['cells']['Discount'], 'on' => $x['cells']['Account'] !== 'Suspended'], $r['rows'])];
    }

    public function ticket(string $id): ?array
    {
        $r = $this->spt->ticket($id);
        if ($r['error']) throw new \RuntimeException('ticket');
        if (!$r['ok']) return null;
        $t = $r['ticket'];
        return ['id' => $t['number'], 'n' => $t['customer'], 'subj' => $t['subject'], 'st' => ['in_progress' => 'In progress'][$t['status']] ?? ucfirst($t['status']),
            'talk' => array_merge($t['first'] !== '' ? [['them', $t['first'], '']] : [], array_map(fn ($m) => [$m['from'] === 'SPT' ? 'you' : 'them', $m['body'], $m['at']], $t['messages']))];
    }

    // ---- prices -----------------------------------------------------------------------------

    /** One device family at a time: its models, their parts, and each part's web and app price on every list. */
    public function prices(string $brand, string $device): array
    {
        $pick = function (array $rows, string $f, string $want): array {
            $all = [];
            foreach ($rows as $r) if (is_array($r[$f] ?? null) && is_string($r[$f]['_id'] ?? null)) $all[$r[$f]['_id']] = (string) ($r[$f]['name'] ?? '');
            asort($all, SORT_NATURAL | SORT_FLAG_CASE);
            return [$all, isset($all[$want]) ? $want : (string) array_key_first($all)];
        };
        $rows = $this->spt->records('product-pricing');
        [$brands, $brand] = $pick($rows, 'brand', $brand);
        if ($brands) $rows = array_filter($rows, fn ($r) => ($r['brand']['_id'] ?? null) === $brand);
        [$devices, $device] = $pick($rows, 'device', $device);
        if ($devices) $rows = array_filter($rows, fn ($r) => ($r['device']['_id'] ?? null) === $device);
        $prices = $this->spt->prices();
        $models = [];
        foreach ($rows as $r) {
            if (!($id = self::id($r))) continue;
            $m = self::text($r, 'model.name') ?: 'Other';
            $models[$m] ??= ['n' => $m, 'parts' => []];
            $models[$m]['parts'][] = ['id' => $id, 'n' => \App\Http\Controllers\RaPriceGridController::partName(self::text($r, 'name'), $m, self::text($r, 'category')), 'sku' => self::text($r, 'sku'), 'p' => (object) ($prices[$id] ?? [])];
        }
        uksort($models, fn ($a, $b) => strnatcasecmp($b, $a)); // newest numbers first
        $named = fn (array $l) => array_map(fn ($id, $n) => ['id' => $id, 'n' => $n], array_keys($l), $l);
        return ['lists' => $named($this->lists()), 'brands' => $named($brands), 'brand' => $brand, 'devices' => $named($devices), 'device' => $device, 'models' => array_values($models)];
    }

    private function lists(): array
    {
        return collect($this->spt->records('price-lists'))->filter(fn ($p) => self::id($p))->mapWithKeys(fn ($p) => [$p['_id'] => mb_substr((string) ($p['name'] ?? 'Price list'), 0, 60)])->all();
    }

    /** The shop's own last price changes from the POS or the app, from the audit. */
    private function changes(int $shop, array $lists): array
    {
        $log = DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where('action', 'spt.price-set')->orderByDesc('id')->limit(20)->get(['details', 'created_at'])
            ->map(fn ($a) => [json_decode((string) $a->details, true) ?: [], $a->created_at])->filter(fn ($a) => !empty($a[0]['ok']))->take(5);
        if ($log->isEmpty()) return [];
        $names = collect($this->spt->records('product-pricing'))->mapWithKeys(fn ($p) => [self::id($p) => self::text($p, 'name')]);
        $pounds = fn ($v) => is_numeric($v) ? '£'.number_format((float) $v, 2) : 'None';
        return $log->map(fn ($a) => ['n' => $names[$a[0]['spt_id'] ?? ''] ?? 'A product', 's' => ($lists[$a[0]['price_list'] ?? ''] ?? 'Price list').', '.(($a[0]['channel'] ?? '') === 'app' ? 'App' : 'Web'),
            'was' => $pounds($a[0]['was'] ?? null), 'now' => $pounds($a[0]['price'] ?? null), 'when' => self::when(Carbon::parse($a[1])->toIso8601String())])->values()->all();
    }

    // ---- plain lists ------------------------------------------------------------------------

    /** Name, a line under it and a status for each record, with the page's own columns or card. */
    public function rows(string $page, string $q, int $no): array
    {
        $r = $this->spt->fetch($page, ['q' => $q, 'page' => $no, 'per_page' => 50]);
        if (!$r['ok']) throw new \RuntimeException($page);
        return ['total' => $r['total'], 'pages' => $r['pages'], 'search' => !empty(RaSptDashboard::PAGES[$page]['search']), 'empty' => RaSptDashboard::PAGES[$page]['empty'] ?? null, 'rows' => array_map(function ($x) {
            if (isset($x['card'])) return ['n' => $x['card']['title'], 's' => implode(' · ', array_filter([$x['card']['text'], $x['card']['meta']], fn ($v) => $v !== '')), 'p' => implode(', ', $x['card']['badges'])];
            $cells = array_filter($x['cells'], fn ($v, $k) => $k !== 'Image' && $v !== '', ARRAY_FILTER_USE_BOTH);
            $status = $cells['Status'] ?? (isset($cells['Stock']) ? $cells['Stock'].' in stock' : '');
            unset($cells['Status'], $cells['Stock']);
            return ['n' => (string) array_shift($cells), 's' => implode(' · ', $cells), 'p' => ucfirst($status)];
        }, $r['rows'])];
    }

    // ---- figures ----------------------------------------------------------------------------

    /** Paid orders that were not cancelled: this week, month and year, each next to the same length of time before it. */
    public static function figures(array $orders, array $verify): array
    {
        $sold = [];
        foreach ($orders as $o) {
            if (mb_strtolower((string) ($o['paymentStatus'] ?? '')) !== 'paid' || mb_strtolower((string) ($o['orderStatus'] ?? '')) === 'cancelled' || !($at = self::at($o['createdAt'] ?? null))) continue;
            $sold[] = [$at, (float) ($o['total'] ?? 0), array_sum(array_map(fn ($i) => is_array($i) ? max(1, (int) ($i['quantity'] ?? 1)) : 0, (array) ($o['items'] ?? [])))];
        }
        $asked = array_filter(array_map(fn ($v) => self::at($v['createdAt'] ?? null), $verify));
        $now = now(self::ZONE);
        $sum = fn (Carbon $a, Carbon $b) => array_sum(array_map(fn ($s) => $s[0] >= $a && $s[0] < $b ? $s[1] : 0, $sold));
        $out = [];
        foreach (['Week' => $now->copy()->startOfWeek(), 'Month' => $now->copy()->startOfMonth(), 'Year' => $now->copy()->startOfYear()] as $k => $from) {
            $prev = ['Week' => $from->copy()->subWeek(), 'Month' => $from->copy()->subMonthNoOverflow(), 'Year' => $from->copy()->subYearNoOverflow()][$k];
            $until = min($from, $prev->copy()->addSeconds((int) $from->diffInSeconds($now)));
            $in = array_filter($sold, fn ($s) => $s[0] >= $from);
            [$rev, $was] = [array_sum(array_column($in, 1)), $sum($prev, $until)];
            $bars = [];
            for ($a = $from->copy(); $a <= $now; $a = $b) {
                $b = ['Week' => $a->copy()->addDay(), 'Month' => $a->copy()->addWeek(), 'Year' => $a->copy()->addMonthsNoOverflow(3)][$k];
                $end = $b->copy()->subDay();
                if ($k === 'Month' && $end->month !== $a->month) $end = $a->copy()->endOfMonth();
                $bars[] = [['Week' => $a->format('D'), 'Month' => $a->format('j').' to '.$end->format('j M'), 'Year' => $a->format('M').' to '.$end->format('M')][$k], $sum($a, $b)];
            }
            $top = max(array_column($bars, 1)) ?: 1;
            $out[$k] = ['revenue' => '£'.number_format($rev, 2), 'change' => $was > 0 ? ($rev >= $was ? 'up ' : 'down ').number_format(abs($rev / $was - 1) * 100).'%' : '', 'orders' => count($in), 'sold' => array_sum(array_column($in, 2)),
                'shops' => count(array_filter($asked, fn ($a) => $a >= $from)), 'bars' => array_map(fn ($b) => [$b[0], (int) round($b[1] / $top * 100), '£'.number_format($b[1], 2)], $bars)];
        }
        return $out;
    }

    /** Best sellers of the last 30 days, by number sold. */
    private static function best(array $orders): array
    {
        $n = [];
        foreach ($orders as $o) {
            if (mb_strtolower((string) ($o['paymentStatus'] ?? '')) !== 'paid' || mb_strtolower((string) ($o['orderStatus'] ?? '')) === 'cancelled' || !($at = self::at($o['createdAt'] ?? null)) || $at < now()->subDays(30)) continue;
            foreach ((array) ($o['items'] ?? []) as $i) if (is_array($i) && ($name = self::text($i, 'name|productId.name|product.name')) !== '') $n[$name] = ($n[$name] ?? 0) + max(1, (int) ($i['quantity'] ?? 1));
        }
        arsort($n);
        $n = array_slice($n, 0, 5, true);
        $top = $n ? max($n) : 1;
        return array_map(fn ($name, $q) => [(string) $name, (int) round($q / $top * 100), $q.' sold'], array_keys($n), $n);
    }

    // ---- small helpers ----------------------------------------------------------------------

    private static function id(array $x): ?string
    {
        return is_string($x['_id'] ?? null) && preg_match('/^[a-f0-9]{24}$/', $x['_id']) ? $x['_id'] : null;
    }

    private static function text(array $x, string $paths): string
    {
        foreach (explode('|', $paths) as $p) { $v = Arr::get($x, $p); if (is_scalar($v) && (string) $v !== '') return mb_substr((string) $v, 0, 200); }
        return '';
    }

    private function contact(array $x, string $spec): string
    {
        return RaSptDashboard::cell($x, $spec);
    }

    private static function ticketStatus(array $t): string
    {
        $s = (string) ($t['status'] ?? '');
        return $s === 'in_progress' ? 'In progress' : ucfirst($s);
    }

    private static function at($v): ?Carbon
    {
        try { return is_string($v) && $v !== '' ? Carbon::parse($v)->timezone(self::ZONE) : null; } catch (\Throwable) { return null; }
    }

    private static function when($v): string
    {
        if (!$at = self::at($v)) return '';
        return $at->isSameDay(now(self::ZONE)) ? 'Today '.$at->format('g:i A') : $at->format($at->year === now(self::ZONE)->year ? 'j M, g:i A' : 'j M Y');
    }
}
