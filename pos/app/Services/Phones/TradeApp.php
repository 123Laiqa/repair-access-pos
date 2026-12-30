<?php

namespace App\Services\Phones;

use App\Http\Middleware\{RaRetailFeatureGate, RaStaffRoleGuard};
use App\Models\User;
use App\Services\AgentPro\EvaVoice;
use App\Services\RaAppWeb;
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Facade, Route};
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The phone trader's view inside the staff app (owner, 30 Dec 2026).
 *
 * The app has no rules of its own. Every job below is one page or button of the POS on the web: the same address, the same checks on
 * role, branch, plan and permission, and the same code that saves. Only the answer differs: figures for the app's screens, not a page.
 */
final class TradeApp
{
    /** What the app may ask for => [verb, the web page or button behind it]. Anything not named here does not exist for the app. */
    public const JOBS = [
        'home' => ['GET', 'ra.phones.home'], 'stock' => ['GET', 'ra.phones'], 'tree' => ['GET', 'ra.phones.tree'], 'find' => ['GET', 'ra.phones.find'], 'edit' => ['POST', 'ra.phones.edit'],
        'rates' => ['GET', 'ra.phones.rates'], 'rate-save' => ['POST', 'ra.phones.rates.save'],
        'deliveries' => ['GET', 'ra.phones.deliveries'], 'delivery' => ['GET', 'ra.phones.delivery'], 'delivery-state' => ['POST', 'ra.phones.delivery.state'],
        'add' => ['GET', 'ra.phones.add'], 'add-check' => ['POST', 'ra.phones.check'], 'add-save' => ['POST', 'ra.phones.save'],
        'move' => ['GET', 'ra.phones.move'], 'move-save' => ['POST', 'ra.phones.move.save'], 'cost-save' => ['POST', 'ra.phones.costs.save'],
        'return' => ['GET', 'ra.phones.return'], 'return-check' => ['POST', 'ra.phones.return.check'], 'return-save' => ['POST', 'ra.phones.return.save'],
        'sale' => ['GET', 'ra.phones.sale'], 'sale-find' => ['POST', 'ra.phones.sale.find'], 'sale-owed' => ['GET', 'ra.phones.sale.owed'], 'sale-save' => ['POST', 'ra.phones.sale.save'], 'sale-add' => ['POST', 'ra.phones.sale.add'],
        'draft-save' => ['POST', 'ra.phones.draft.save'], 'drafts' => ['GET', 'ra.phones.drafts'], 'sales' => ['GET', 'ra.accounts.sales'], 'whatsapp' => ['POST', 'ra.accounts.whatsapp'], 'email' => ['POST', 'ra.accounts.email'],
        'tradein' => ['GET', 'ra.phones.tradein'], 'tradein-save' => ['POST', 'ra.phones.tradein.save'],
        'repairs' => ['GET', 'ra.phones.repairs'], 'repair-new' => ['GET', 'ra.phones.repairs.new'], 'repair-save' => ['POST', 'ra.phones.repairs.store'], 'booking' => ['GET', 'ra.phones.repairs.booking'],
        'handover' => ['GET', 'ra.phones.repairs.handover'], 'handover-find' => ['POST', 'ra.phones.repairs.find'], 'handover-save' => ['POST', 'ra.phones.repairs.save'],
        'accounts' => ['GET', 'ra.accounts'], 'account' => ['GET', 'ra.accounts.show'], 'account-save' => ['POST', 'ra.accounts.store'], 'pay' => ['GET', 'ra.accounts.pay'], 'pay-save' => ['POST', 'ra.accounts.money'],
        'day' => ['GET', 'ra.phones.day'], 'day-close' => ['POST', 'ra.phones.day.close'],
    ];
    /** A returns page needs to know which way the phones go. */
    private const KIND = ['return', 'return-check', 'return-save'];
    private const UNIT = ['id', 'serial', 'status', 'place', 'type', 'make', 'model', 'capacity', 'grade', 'colour', 'extra_info', 'purchase', 'extra', 'cost', 'price', 'supplier', 'branch', 'here'];

    /** Off unless the shop is named, and only for the people who have this shop's phone pages on the web and the POS's pages in the app. */
    public static function for(User $u): bool
    {
        return EvaVoice::named((string) config('ra_mobile_staff.trade_shops'), (int) $u->ra_shop_id) && PhoneTrade::for($u) && RaAppWeb::for($u);
    }

    /** What the app needs before its first screen: the shop's own menu, and what this person may do. */
    public static function setup(User $u): ?array
    {
        if (!self::for($u)) return null;
        $menu = [];
        foreach (PhoneMenu::groups($u) as $key => $g) {
            $items = [];
            foreach ($g['items'] as $i) {
                if (isset($i['head'])) $items[] = ['head' => $i['head']];
                elseif (!RaAppWeb::leftOut((string) parse_url($i['url'], PHP_URL_PATH))) $items[] = ['words' => $i['words'], 'to' => self::path($i['url'])];
            }
            if (array_filter($items, fn ($i) => isset($i['to']))) $menu[] = ['key' => $key, 'title' => $g['title'], 'items' => $items];
        }
        return ['menu' => $menu, 'may' => array_map(fn ($t) => PhoneRules::may($u, $t), array_combine($k = array_keys(PhoneRules::TICKS), $k)), 'max' => (int) config('ra_phone_trade.max_sell')];
    }

    public static function run(Request $app, User $u, string $job, ?string $id): JsonResponse
    {
        [$verb, $name] = self::JOBS[$job] ?? abort(404);
        abort_unless($app->isMethod($verb), 405);
        $route = Route::getRoutes()->getByName($name) ?? abort(404);
        $needs = $route->parameterNames();
        abort_if(count($needs) !== ($id === null ? 0 : 1) || ($id !== null && !preg_match(in_array($job, self::KIND, true) ? '/^(customer|supplier)$/D' : '/^\d{1,18}$/D', $id)), 404);

        // The web page's own request, made here instead of by a browser. A download is not a screen, so it can't be asked for.
        $r = Request::create(route($name, $needs ? [$needs[0] => $id] : []), $verb, $verb === 'GET' ? array_diff_key($app->query(), ['format' => 1]) : $app->post(), [], [], ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => $app->ip()]);
        $r->headers->set('Accept', 'application/json');
        $r->setUserResolver(fn () => $u);
        $r->setLaravelSession($session = app('session.store'));
        $route = (clone $route)->bind($r)->setContainer(app())->setRouter(app('router'));
        $r->setRouteResolver(fn () => $route);

        app()->instance('request', $r);
        Facade::clearResolvedInstance('request');
        try {
            $out = app(RaRetailFeatureGate::class)->handle($r, fn ($r) => app(RaStaffRoleGuard::class)->handle($r, fn () => $route->run()));
            $say = $session->pull('message');
            $errors = $session->pull('errors');
        } finally {
            app()->instance('request', $app);
            Facade::clearResolvedInstance('request');
        }

        if ($errors && $errors->any()) throw ValidationException::withMessages($errors->getMessages());
        if ($out instanceof View) {
            $v = $out->getData();
            if ($job === 'stock' && ($by = (string) $app->query('by')) !== '') return response()->json(self::kinds((int) $u->ra_shop_id, $v, $by));
            return response()->json(self::shape($job, $v));
        }
        if ($out instanceof RedirectResponse) {
            $to = $out->getTargetUrl();
            return response()->json(['message' => $say, 'to' => str_starts_with($to, url('/')) ? self::path($to) : null] + ($job === 'whatsapp' ? ['open' => $to] : []));
        }
        abort_unless($out instanceof JsonResponse, 404);
        $x = $out->getData(true);
        if (isset($x['url'])) $x['to'] = self::path($x['url']);
        unset($x['url']);
        return response()->json($x + ($say ? ['message' => $say] : []), $out->getStatusCode());
    }

    private static function path(string $url): string
    {
        $p = parse_url($url);
        return ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '').(isset($p['fragment']) ? '#'.$p['fragment'] : '');
    }

    /** @return array<string, mixed> only the named parts of a record */
    private static function pick(object|array|null $x, array $keys): ?array
    {
        if ($x === null) return null;
        $x = $x instanceof \Illuminate\Database\Eloquent\Model ? $x->getAttributes() : (array) $x;
        $out = [];
        foreach ($keys as $k) $out[$k] = $x[$k] ?? null;
        return $out;
    }

    private static function all(iterable $rows, array $keys): array
    {
        $out = [];
        foreach ($rows as $x) $out[] = self::pick($x, $keys);
        return $out;
    }

    private static function name(object $u): string
    {
        return trim(implode(' ', array_filter([$u->make && stripos((string) $u->model, (string) $u->make) !== 0 ? $u->make : '', $u->model, $u->capacity])));
    }

    private static function units(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $u) $out[] = ['name' => self::name($u)] + self::pick($u, self::UNIT);
        return $out;
    }

    /** The phones in one place put together by model, size and grade, or the phones of one such kind. The web page has already checked the branches. */
    private static function kinds(int $shop, array $v, string $by): array
    {
        $ids = $v['branch'] ? [$v['branch']] : collect($v['branches'])->pluck('id')->all();
        $kinds = PhoneStock::dress($shop, PhoneStock::query($shop, $ids)->whereIn('u.status', $v['place'] !== '' ? [$v['place']] : PhoneMoves::owned())->orderBy('u.id')->get())
            ->groupBy(fn ($u) => substr(hash('sha256', json_encode([(string) $u->type, self::name($u), (string) $u->grade])), 0, 20));
        if ($by !== 'model') return ['rows' => self::units($kinds->get($by, [])), 'places' => (object) $v['places']];
        return ['places' => (object) $v['places'], 'kinds' => $kinds->map(fn ($g, $key) => ['key' => $key, 'name' => self::name($g[0]), 'type' => (string) $g[0]->type, 'grade' => (string) $g[0]->grade, 'n' => $g->count(), 'low' => $g->min('price'), 'high' => $g->max('price')])
            ->sortBy(fn ($k) => $k['name'].' '.$k['grade'], SORT_NATURAL | SORT_FLAG_CASE)->values()->all()];
    }

    private static function people(iterable $rows): array
    {
        return self::all($rows, ['id', 'name', 'phone']);
    }

    /** One page of a list, with money as pence and the rest as the web list says it. */
    private static function page(array $v, array $keys): array
    {
        return ['rows' => array_map(function ($row) use ($keys, $v) {
            $o = self::pick($row, $keys);
            foreach ($o as $k => $x) if (in_array($v['cols'][$k][1] ?? '', ['day', 'time'], true)) $o[$k] = PhoneList::words($x, $v['cols'][$k][1]);
            return $o + ['small' => (object) ($row['_small'] ?? []), 'n' => isset($row['_to']) ? (int) preg_replace('/\D/', '', basename((string) parse_url(reset($row['_to']), PHP_URL_PATH))) : null] + (isset($row['_key']) ? ['key' => $row['_key']] : []);
        }, $v['list']->items()), 'page' => $v['list']->currentPage(), 'pages' => $v['list']->lastPage(), 'count' => $v['list']->total()];
    }

    /** The screen's figures out of the web page's own data. Only what is named here leaves the server. */
    private static function shape(string $job, array $v): array
    {
        $yes = fn ($x) => $x instanceof \Illuminate\Support\Collection ? $x->values()->all() : array_values((array) $x);
        $b = fn () => self::all($v['branches'], ['id', 'name']);
        $banks = fn () => self::all($v['banks'], ['id', 'name']);
        return match ($job) {
            'home' => ['from' => $v['from'], 'to' => $v['to'], 'over' => $v['over'], 'months' => $v['months'], 'top' => self::all($v['top'], ['name', 'n']), 'place' => (object) collect($v['place'])->all(), 'other' => $v['other'], 'returned' => $v['returned'], 'repairs' => array_map(fn ($x) => [$x[0], $x[1]], $v['repairs'])],
            'stock' => ['rows' => self::units($v['page']->items()), 'page' => $v['page']->currentPage(), 'pages' => $v['page']->lastPage(), 'count' => $v['page']->total(), 'places' => (object) $v['places'], 'branches' => $b()],
            'tree' => ['tree' => $v['tree'], 'order' => $v['order'], 'have' => $v['have'], 'ready' => $v['ready']],
            'find' => ['h' => $v['h'] ? ['u' => self::units([$v['h']['u']])[0], 'line' => array_map(fn ($l) => [PhoneList::words($l[0], 'time'), $l[1], $l[2], $l[3], $l[4], $l[5]], $v['h']['line']), 'costs' => self::all($v['h']['costs'], ['id', 'what', 'pence']), 'sales' => self::all($v['h']['sales'], ['id', 'status', 'line_pence', 'customer', 'sale_type'])] : null],
            'rates' => self::page($v, ['price', 'type', 'make', 'model', 'capacity', 'grade', 'cost', 'total']),
            'deliveries' => self::page($v, ['id', 'on', 'supplier', 'branch', 'expected', 'entered', 'cost', 'reference', 'note', 'person', 'state']),
            'delivery' => ['batch' => self::pick($v['batch'], ['id', 'ra_branch_id', 'ra_po_supplier_id', 'supplier', 'reference', 'received_on', 'note', 'expected_count', 'unit_count', 'cost_pence', 'finished']), 'units' => self::units($v['units'])],
            'add', 'add-check' => ['branches' => $b(), 'suppliers' => self::all($v['suppliers'], ['id', 'name']), 'vat' => (bool) $v['vat'], 'lists' => array_map($yes, $v['lists']), 'place' => $v['d']['place'] ?? null, 'into' => self::pick($v['into'], ['id', 'supplier', 'reference', 'received_on', 'expected_count', 'unit_count']), 'key' => $v['key'] ?? null,
                'check' => $v['check'] ? ['ready' => $v['check']['ready'], 'problems' => $v['check']['problems'], 'cost' => $v['check']['cost'], 'rows' => self::all($v['check']['rows'], ['line', 'imei', 'make', 'model', 'capacity', 'grade', 'colour', 'purchase', 'sale', 'why'])] : null],
            'move' => ['grades' => $yes($v['grades']), 'colours' => $yes($v['colours']), 'staff' => self::all($v['staff'], ['id', 'name']), 'places' => PhoneMoves::PLACES],
            'return', 'return-check' => ['kind' => $v['kind'], 'place' => $v['d']['place'] ?? null, 'people' => self::people($v['people']), 'suppliers' => self::all($v['suppliers'], ['id', 'name']), 'money' => PhoneReturns::MONEY,
                'check' => $v['check'] ? ['rows' => array_map(fn ($u) => ['name' => $v['kind'] === 'customer' ? $u->product_name : $u->name, 'pence' => (int) ($v['kind'] === 'customer' ? $u->line_pence : $u->credit)] + self::pick($u, ['serial', 'sale', 'customer', 'place']), array_values(collect($v['check']['rows'])->all())), 'bad' => array_map(fn ($k, $w) => [(string) $k, $w], array_keys($v['check']['bad']), $v['check']['bad']), 'pence' => (int) $v['check']['pence']] : null],
            'sale' => ['token' => $v['token'], 'branches' => $b(), 'branch' => $v['branch'], 'people' => self::people($v['people']), 'types' => $v['types'], 'rules' => $v['rules'], 'taxes' => (object) $v['taxes'], 'vat' => (object) collect($v['vatNumbers'])->all(), 'banks' => $banks(), 'more' => (bool) $v['more'], 'drafts' => $v['drafts'], 'dates' => (bool) $v['dates'],
                'currencies' => (object) $v['currencies'], 'rates' => (object) collect($v['rates'])->all(), 'uses' => (object) collect($v['uses'])->all(), 'pre' => $v['pre'], 'draft' => $v['draft']['id'] ?? null, 'suppliers' => self::all($v['suppliers'], ['id', 'name'])],
            'drafts' => ['rows' => array_map(fn ($d) => ['updated_at' => PhoneList::words($d['updated_at'], 'time')] + $d, self::all($v['drafts'], ['id', 'items', 'pence', 'updated_at', 'customer', 'person']))],
            'sales' => ['rows' => array_map(fn ($s) => ['created_at' => PhoneList::words($s['created_at'], 'time')] + $s, self::all($v['page']->items(), ['id', 'created_at', 'company', 'phone', 'email', 'language', 'items', 'total', 'discount', 'due', 'pay', 'type', 'note', 'person', 'status'])), 'page' => $v['page']->currentPage(), 'pages' => $v['page']->lastPage(), 'count' => $v['page']->total()],
            'tradein' => ['branches' => $b(), 'people' => self::people($v['people']), 'vat' => (bool) $v['vat'], 'banks' => $banks(), 'lists' => array_map($yes, $v['known']), 'ids' => \App\Services\RaSellerIds::on((int) auth()->user()->ra_shop_id)],
            'repairs' => self::page($v, ['id', 'at', 'customer', 'phone', 'item', 'fault', 'due', 'cost', 'status', 'by']),
            'repair-new' => ['branches' => $b(), 'people' => self::people($v['people']), 'key' => $v['key'], 'pins' => (bool) $v['pins'], 'makes' => $yes($v['makes']), 'models' => $yes($v['models'])],
            'booking' => ['id' => (int) $v['b']->id, 'who' => self::pick($v['who'], ['name', 'phone']), 'rows' => array_map(fn ($t) => ['id' => (int) $t->id, 'code' => PhoneRepairs::code((int) $t->id), 'item' => trim($t->device_brand.' '.$t->device_model), 'imei' => $t->imei_serial, 'fault' => $t->fault, 'cost' => (int) $t->quote_pence, 'due' => PhoneList::words($t->due_date, 'day'), 'state' => $t->status, 'status' => PhoneRepairs::status($t->status), 'paid' => $v['paid'][$t->id] ?? 0], $yes($v['rows']))],
            'handover' => ['add' => $v['add'], 'key' => $v['key'], 'banks' => $banks(), 'first' => $v['first'], 'outcomes' => PhoneRepairs::OUTCOMES, 'ways' => PhoneRepairs::WAYS],
            'accounts' => self::page($v, ['name', 'contact', 'phone', 'type', 'last', 'currency', 'balance']) + ['owed' => $v['owed'], 'owe' => $v['owe'], 'show' => $v['show']],
            'account' => ['id' => (int) $v['a']->id, 'name' => $v['a']->name, 'kind' => $v['a']->kind, 'type' => Accounts::kind($v['a']), 'contact' => $v['a']->contact, 'phone' => $v['a']->phone, 'balance' => (int) $v['balance'], 'advance' => (int) $v['advance'],
                'lines' => array_map(fn ($l) => ['on' => PhoneList::words(substr((string) $l[0], 0, 10), 'day'), 'what' => $l[1], 'details' => $l[2], 'plus' => (int) $l[3], 'minus' => (int) $l[4], 'balance' => (int) $l[7]], array_slice(array_reverse($v['lines']), 0, 200)), 'more' => max(0, count($v['lines']) - 200)],
            'pay' => ['way' => $v['way'], 'one' => $v['one'] ? (int) $v['one']->id : null, 'accounts' => array_map(fn ($a) => ['id' => (int) $a->id, 'name' => $a->name, 'phone' => $a->phone, 'kind' => $a->kind, 'type' => Accounts::kind($a), 'customer' => $a->ra_customer_id ? (int) $a->ra_customer_id : null, 'balance' => (int) $a->balance], $yes($v['accounts'])), 'banks' => $banks(), 'branches' => $b(), 'methods' => Accounts::METHODS],
            'day' => ['branches' => $b(), 'branch' => (int) $v['branch']->id, 'day' => $v['day'], 'today' => $v['today'], 'rows' => $v['rows'], 'sold' => self::pick($v['sold'], ['n', 'p']), 'open' => $v['open'] ? (int) $v['open']->id : null, 'closed' => count($v['closed']), 'expected' => $v['expected'], 'can' => $v['can'], 'coins' => array_map(fn ($p, $n) => [$p, $n], array_keys(\App\Services\Till\RaTillCare::CASH), \App\Services\Till\RaTillCare::CASH),
                'shifts' => $v['shifts'] === null ? null : self::shifts($v['shifts'])],
        };
    }

    private static function shifts(iterable $rows): array
    {
        $H = \App\Services\RaStaffHours::class;
        $at = fn ($t) => $t ? $H::local($t)->format('H:i') : '';
        $out = [];
        foreach ($rows as $s) {
            $all = intdiv((int) \Carbon\CarbonImmutable::parse($s->started_at, 'UTC')->diffInSeconds(\Carbon\CarbonImmutable::parse($s->ended_at ?? now(), 'UTC')), 60);
            $out[] = ['name' => $s->person, 'in' => $at($s->started_at), 'out' => $at($s->ended_at), 'break' => $H::hm(max(0, $all - $s->minutes)), 'hours' => $H::hm($s->minutes)];
        }
        return $out;
    }
}
