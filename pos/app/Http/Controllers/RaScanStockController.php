<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Phones\PhoneTrade;
use App\Services\RaScanStock as S;
use App\Support\{RaActiveBranch, RaShopFeatures};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule, ValidationException};

/** Stock In and Stock Out by IMEI scan. Every address here is 404 for a shop without the switch (RA_SCAN_STOCK_SHOPS). */
class RaScanStockController extends Controller
{
    public const STORAGE = ['8GB', '16GB', '32GB', '64GB', '128GB', '256GB', '512GB', '1TB', '2TB'];

    private function user(Request $r, array $roles, string $feature): User
    {
        $u = $r->user();
        abort_unless($u && S::on((int) $u->ra_shop_id), 404);
        abort_unless($u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, $roles, true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        abort_unless(RaShopFeatures::allows((int) $u->ra_shop_id, $feature), 404);
        return $u;
    }

    private function boss(Request $r): User
    {
        return $this->user($r, ['owner', 'manager'], 'retail-stock');
    }

    private function counter(Request $r): User
    {
        return $this->user($r, ['owner', 'manager', 'cashier'], 'retail-checkout');
    }

    private static function adds(User $u): bool
    {
        return in_array($u->ra_role, ['owner', 'manager'], true) && RaShopFeatures::allows((int) $u->ra_shop_id, 'retail-stock');
    }

    private static function text(Request $r, string $key, int $max = 60): string
    {
        $v = $r->query($key);
        return is_string($v) ? PhoneTrade::clean($v, $max) : '';
    }

    /** What was scanned, as up to two IMEIs: [first, second, what was wrong]. A box can show both. */
    private static function scanned(Request $r): array
    {
        [$a, $b] = [self::text($r, 'imei'), self::text($r, 'imei2')];
        $imei = S::imei($a);
        $second = S::imei($b);
        if ($a !== '' && !$imei) return [null, null, 'That is not an IMEI. An IMEI has 15 digits; dial *#06# on the phone to see it.'];
        return [$imei, $second === $imei ? null : $second, null];
    }

    // ---------------------------------------------------------------- Stock In

    public function in(Request $r)
    {
        $u = $this->boss($r);
        $shop = (int) $u->ra_shop_id;
        [$imei, $second, $bad] = self::scanned($r);
        $look = null;
        $form = null;
        if ($imei) {
            $look = S::look($shop, $imei);
            // Either number finds the phone, so the second one is asked about too.
            if ($second && in_array($look['k'], ['new', 'gone'], true) && ($other = S::look($shop, $second))['k'] !== 'new' && ($look['k'] === 'new' || (int) $other['unit']->id !== (int) $look['unit']->id)) $look = $other;
            if (in_array($look['k'], ['new', 'gone'], true)) $form = $this->form($r, $u, $imei, $second, $look);
        }
        return view('ra.scan_stock_in', ['imei' => $imei, 'typed' => self::text($r, 'imei'), 'bad' => $bad, 'look' => $look, 'form' => $form, 'branches' => RaActiveBranch::allowed($u), 'here' => RaActiveBranch::id($u),
            'buys' => RaShopFeatures::allows($shop, 'retail-buyback'), 'returns' => RaShopFeatures::allows($shop, 'retail-returns'), 'sells' => RaShopFeatures::allows($shop, 'retail-checkout'), 'wizard' => (bool) config('ra_pos_tools.stock_wizard'), 'second' => $second]);
    }

    /** Everything the form starts with: what was typed last time if it was sent back, else the best guess. */
    private function form(Request $r, User $u, string $imei, ?string $second, array $look): array
    {
        $shop = (int) $u->ra_shop_id;
        $last = (array) $r->session()->get('ra_scan_stock_last', []);
        $guess = S::guess($shop, $imei, isset($last['product']) ? (int) $last['product'] : null);
        $old = $r->old('items') ? $r->old() : [];
        $product = $old ? (int) ($old['product_id'] ?? 0) : ($look['k'] === 'gone' ? (int) $look['unit']->ra_product_id : 0);
        $rows = [];
        foreach ((array) ($old['items'] ?? []) as $x) if (is_array($x)) $rows[] = ['imei' => (string) ($x['imei'] ?? ''), 'second' => (string) ($x['second'] ?? '')];
        $keep = fn (string $k, $else = '') => is_scalar($old[$k] ?? null) ? (string) $old[$k] : (string) ($old ? '' : $else);
        $suppliers = DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->orderBy('name')->limit(500)->get(['id', 'name']);
        return ['rows' => $rows ?: [['imei' => $imei, 'second' => $second ?? ($look['unit']->second ?? '')]], 'guess' => $guess, 'product' => $product ? S::product($shop, $product) : null,
            'make' => $keep('make', $guess['make']), 'model' => $keep('model', $guess['model']), 'storage' => $keep('storage'), 'colour' => $keep('colour'), 'condition' => $keep('condition'), 'price' => $keep('price'), 'paid' => $keep('paid'),
            'from' => $keep('from', $last['from'] ?? ''), 'supplier' => (int) $keep('supplier_id', $last['supplier'] ?? 0), 'branch' => (int) $keep('branch_id', RaActiveBranch::id($u)),
            'suppliers' => $suppliers, 'conditions' => S::conditions($shop), 'counted' => (array) $r->session()->get('ra_scan_counted', []), 'gone' => $look['k'] === 'gone' ? $look['say'] : null];
    }

    /** One more phone for the form that is open: can it be added? */
    public function inLook(Request $r)
    {
        $u = $this->boss($r);
        [$imei, $second, $bad] = self::scanned($r);
        if (!$imei) return response()->json(['ok' => false, 'say' => $bad ?? 'Scan or type an IMEI.']);
        foreach (array_filter([$imei, $second]) as $one) {
            $l = S::look((int) $u->ra_shop_id, $one);
            if (!in_array($l['k'], ['new', 'gone'], true)) return response()->json(['ok' => false, 'imei' => $one, 'say' => ($l['k'] === 'sold' ? 'Sold before. ' : 'Already in stock. ').$l['say']]);
        }
        return response()->json(['ok' => true, 'imei' => $imei, 'second' => $second, 'say' => 'Added to the list.']);
    }

    public function models(Request $r)
    {
        $u = $this->boss($r);
        return response()->json(S::find((int) $u->ra_shop_id, self::text($r, 'q', 80)));
    }

    public function save(Request $r)
    {
        $u = $this->boss($r);
        $shop = (int) $u->ra_shop_id;
        $typed = $r->filled('product_id') ? 'exclude' : 'required'; // a phone from the list brings its own details
        $d = $r->validate([
            'items' => 'required|array|min:1|max:100', 'items.*.imei' => 'required|string|max:60', 'items.*.second' => 'nullable|string|max:60',
            'branch_id' => 'required|integer', 'from' => ['required', Rule::in(array_keys(S::FROM))], 'product_id' => 'nullable|integer|min:1',
            'make' => $typed.'|string|max:60', 'model' => $typed.'|string|max:100',
            'storage' => [$typed, Rule::in(['none', ...self::STORAGE])], 'colour' => ($typed === 'exclude' ? 'exclude' : 'nullable').'|string|max:60', 'condition' => $typed.'|string|max:60',
            'price' => 'required|string|max:20', 'paid' => 'nullable|string|max:20', 'supplier_id' => 'nullable|integer', 'counted' => 'nullable|string|max:20',
        ], ['items.*' => 'Scan at least one IMEI.', 'from.required' => 'Say where the phone came from.', 'make.required' => 'Type the make, like Apple.', 'model.required' => 'Type the model, like iPhone 13.',
            'storage.*' => 'Choose the storage.', 'condition.required' => 'Choose the condition.', 'price.required' => 'Type the price you sell it for.']);
        $list = [];
        foreach ($d['items'] as $x) {
            $imei = S::imei($x['imei']);
            $second = trim((string) ($x['second'] ?? '')) === '' ? null : S::imei($x['second']);
            if (!$imei || ($second === null && trim((string) ($x['second'] ?? '')) !== '')) $this->back($r, $d, ['imei' => ($imei ? $x['second'] : $x['imei']).' is not an IMEI. An IMEI has 15 digits; dial *#06# on the phone to see it.']);
            $list[] = ['imei' => $imei, 'second' => $second === $imei ? null : $second];
        }
        $branch = RaActiveBranch::allowed($u)->firstWhere('id', (int) $d['branch_id']);
        if (!$branch) $this->back($r, $d, ['branch_id' => 'Choose one of your branches.']);
        try {
            $sale = PhoneTrade::pence($d['price'], 'the price', 'price');
            $paid = PhoneTrade::pence($d['paid'] ?? null, 'what you paid', 'paid');
            if (!$sale) throw ValidationException::withMessages(['price' => 'Type the price you sell it for.']);
            if ($sale > 100000000 || $paid > 100000000) throw ValidationException::withMessages(['price' => 'Check the price. It is too high.']);
            $product = isset($d['product_id']) ? (int) $d['product_id'] : null;
            $t = fn (string $k) => PhoneTrade::clean($d[$k] ?? '', 100);
            $x = ['type' => 'Phone', 'make' => $t('make'), 'model' => $t('model'), 'capacity' => ($d['storage'] ?? 'none') === 'none' ? '' : $d['storage'], 'grade' => $t('condition'), 'colour' => $t('colour'), 'sale' => $sale];
            if ($d['from'] === 'customer') return $this->buy($u, (int) $branch->id, $list, $product, $x);
            $supplier = $d['from'] === 'purchase' && !empty($d['supplier_id']) ? DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->where('id', $d['supplier_id'])->value('id') : null;
            // Phones already counted without an IMEI: ask, so one phone is never in stock twice.
            $have = $product ? S::product($shop, $product) : null;
            $counted = S::counted($shop, (int) $branch->id, $have['make'] ?? $x['make'], $have['model'] ?? $x['model'], $have['storage'] ?? $x['capacity'], $have['name'] ?? '');
            $answer = (string) ($d['counted'] ?? '');
            if ($counted && $answer !== 'no' && !in_array((int) $answer, array_column($counted, 'id'), true)) {
                $r->session()->flash('ra_scan_counted', $counted);
                throw ValidationException::withMessages(['counted' => 'You already count phones like this without an IMEI. Say if this is one of them.']);
            }
            if ($counted) $r->session()->flash('ra_scan_counted', $counted); // in case something else stops the save
            $done = S::add($shop, (int) $u->id, (int) $branch->id, $list, ['product' => $product, 'x' => $x, 'reason' => $d['from'], 'paid' => $paid, 'supplier' => $supplier ? (int) $supplier : null, 'counted' => $counted ? (int) $answer ?: null : null]);
        } catch (ValidationException $e) {
            $this->back($r, $d, $e->errors());
        }
        $r->session()->forget('ra_scan_counted');
        $r->session()->put('ra_scan_stock_last', ['product' => $done['product'], 'from' => $d['from'], 'supplier' => $supplier]);
        return redirect()->route('ra.scan-stock.in')->with('message', 'Added '.($done['n'] > 1 ? $done['n'].' × ' : '').$done['name'].' to '.$branch->name.'. Scan the next one.');
    }

    /** Back to the same form, on the first phone that can still be added, so a refresh keeps working. */
    private function back(Request $r, array $d, array $errors): never
    {
        $all = collect($d['items'])->map(fn ($x) => S::imei($x['imei']))->filter()->unique();
        $first = $all->first(fn ($i) => in_array(S::look((int) $r->user()->ra_shop_id, $i)['k'], ['new', 'gone'], true)) ?? $all->first();
        throw ValidationException::withMessages($errors)->redirectTo(route('ra.scan-stock.in', $first ? ['imei' => $first] : []));
    }

    /** Bought from a customer: Buy a device records the seller, with the phone and its IMEI filled in. Nothing goes into stock here. */
    private function buy(User $u, int $branch, array $list, ?int $product, array $x)
    {
        $shop = (int) $u->ra_shop_id;
        if (!RaShopFeatures::allows($shop, 'retail-buyback')) throw ValidationException::withMessages(['from' => 'Buying from customers is switched off in Plugins.']);
        if (count($list) > 1) throw ValidationException::withMessages(['from' => 'Phones bought from a customer go in one at a time, so each one has its seller.']);
        $l = S::look($shop, $list[0]['imei']);
        if (!in_array($l['k'], ['new', 'gone', 'sold'], true)) throw ValidationException::withMessages(['imei' => 'Already in stock: '.$l['say']]);
        $id = DB::transaction(function () use ($shop, $product, $x) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $id = S::resolve($shop, $product, $x);
            S::price($shop, $id, $x['sale']);
            return $id;
        }, 3);
        if (!DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('product_id', $id)->where('channel', 'buy')->exists())
            throw ValidationException::withMessages(['from' => 'That phone is not set up as one you buy in. Press Change the details and fill in the make and model.']);
        return redirect()->route('ra.catalog.index', array_filter(['tab' => 'intakes', 'branch' => $branch, 'product' => $id, 'imei' => $list[0]['imei'], 'imei2' => $list[0]['second']]));
    }

    // ---------------------------------------------------------------- Stock Out

    public function out(Request $r)
    {
        $u = $this->counter($r);
        $shop = (int) $u->ra_shop_id;
        [$imei, $second, $bad] = self::scanned($r);
        $boss = self::adds($u);
        $here = RaActiveBranch::id($u);
        $mine = RaActiveBranch::allowed($u);
        $look = $imei ? S::sell($shop, $imei, $here, $boss) : null;
        if ($second && $look['k'] === 'new' && ($other = S::sell($shop, $second, $here, $boss))['k'] !== 'new') $look = $other;
        return view('ra.scan_stock_out', ['imei' => $imei, 'second' => $second, 'typed' => self::text($r, 'imei'), 'bad' => $bad, 'look' => $look, 'here' => $here, 'branches' => $mine, 'boss' => $boss,
            'mine' => $look && $look['unit'] && $mine->contains('id', (int) $look['unit']->ra_branch_id), 'gone' => $boss ? S::takenOut($shop, $mine->pluck('id')->all()) : collect()]);
    }

    /** Why the till can't add this IMEI, in plain words. */
    public function outLook(Request $r)
    {
        $u = $this->counter($r);
        $branch = (int) $r->query('branch');
        abort_unless(RaActiveBranch::allowed($u)->contains('id', $branch), 403);
        $imei = S::imei(self::text($r, 'imei'));
        return response()->json($imei ? array_intersect_key(S::sell((int) $u->ra_shop_id, $imei, $branch, self::adds($u)), ['k' => 1, 'say' => 1, 'can' => 1]) : ['k' => 'bad', 'say' => 'That is not an IMEI.', 'can' => false]);
    }

    public function takeOut(Request $r)
    {
        $u = $this->boss($r);
        $d = $r->validate(['imei' => 'required|string|max:60', 'kind' => ['required', Rule::in(array_keys(S::OUT))], 'why' => 'required|string|min:3|max:300'],
            ['kind.required' => 'Say if the phone is faulty or lost.', 'why.required' => 'Give a reason.', 'why.min' => 'Give a reason of a few words.']);
        $why = PhoneTrade::clean($d['why'], 300);
        $imei = S::imei($d['imei']);
        if (!$imei || mb_strlen($why) < 3) throw ValidationException::withMessages($imei ? ['why' => 'Give a reason.'] : ['imei' => 'That is not an IMEI.']);
        $was = S::takeOut((int) $u->ra_shop_id, (int) $u->id, RaActiveBranch::allowed($u)->pluck('id')->map(fn ($i) => (int) $i)->all(), $imei, $d['kind'], $why);
        return redirect()->route('ra.scan-stock.out')->with('message', "$was->name was taken out of stock at $was->branch.");
    }
}
