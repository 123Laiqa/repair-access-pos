<?php

namespace App\Http\Controllers;

use App\Services\RaPriceLists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Trade POS: named customer price lists. Owners and managers manage them; counter staff see which applies. */
final class RaPriceListController extends Controller
{
    private function staff(Request $request, array $roles = RaPriceLists::MANAGERS): int
    {
        $u = $request->user();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && in_array($u->ra_role, $roles, true) && $u->ra_shop_id, 403);
        abort_unless(RaPriceLists::available(), 404);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    private function audit(Request $request, int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $request->user()->id, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function list(int $shop, int $id): object
    {
        $list = RaPriceLists::find($shop, $id, false);
        abort_unless($list, 404);
        return $list;
    }

    public function index(Request $request)
    {
        $shop = $this->staff($request);
        $lists = RaPriceLists::lists($shop, false);
        $counts = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNotNull('price_list_id')->groupBy('price_list_id')->selectRaw('price_list_id, count(*) as n')->pluck('n', 'price_list_id');
        $items = DB::table('ra_price_list_items')->where('ra_shop_id', $shop)->groupBy('price_list_id')->selectRaw('price_list_id, count(*) as n')->pluck('n', 'price_list_id');
        $open = $request->integer('list') ? RaPriceLists::find($shop, $request->integer('list'), false) : null;
        $openItems = $open ? DB::table('ra_price_list_items as i')->join('ra_products as p', function ($j) {
            $j->on('p.id', '=', 'i.ra_product_id')->on('p.ra_shop_id', '=', 'i.ra_shop_id');
        })->where('i.price_list_id', $open->id)->orderBy('p.name')->limit(500)->get(['i.id', 'i.price_pence', 'p.name', 'p.sku', 'p.price_pence as retail_pence']) : collect();
        $settings = DB::table('ra_shop_trade_settings')->where('ra_shop_id', $shop)->first();
        $default = $settings->counter_price_list_id ?? null;
        $tradeOnly = (bool) ($settings->app_prices_trade_only ?? false);
        $priceAccess = \App\Services\RaTradeBuyers::websitePriceAccess($shop);
        $buyers = DB::table('ra_trade_buyer_accounts as b')->join('ra_storefront_accounts as a', function ($j) {
            $j->on('a.id', '=', 'b.storefront_account_id')->on('a.ra_shop_id', '=', 'b.ra_shop_id');
        })->where('b.ra_shop_id', $shop)->where('b.status', 'approved')->orderBy('a.email')->get(['b.id', 'a.email', 'b.updated_at']);
        return view('ra.price-lists.index', compact('lists', 'counts', 'items', 'open', 'openItems', 'default', 'tradeOnly', 'buyers', 'priceAccess'));
    }

    public function store(Request $request)
    {
        $shop = $this->staff($request);
        $data = RaPriceLists::validateList($request->all());
        if (DB::table('ra_price_lists')->where('ra_shop_id', $shop)->where('name', $data['name'])->exists()) {
            throw ValidationException::withMessages(['name' => 'A price list with this name already exists.']);
        }
        $id = DB::table('ra_price_lists')->insertGetId($data + ['ra_shop_id' => $shop, 'active' => true, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $shop, 'price_list.created', ['price_list_id' => $id] + $data);
        return redirect()->route('ra.price-lists.index', ['list' => $id])->with('message', 'Price list “'.$data['name'].'” created.');
    }

    public function update(Request $request, int $id)
    {
        $shop = $this->staff($request);
        $list = $this->list($shop, $id);
        $data = RaPriceLists::validateList($request->all());
        if (DB::table('ra_price_lists')->where('ra_shop_id', $shop)->where('name', $data['name'])->where('id', '!=', $id)->exists()) {
            throw ValidationException::withMessages(['name' => 'A price list with this name already exists.']);
        }
        $data['active'] = $request->boolean('active');
        if (!$data['active'] && (int) DB::table('ra_shop_trade_settings')->where('ra_shop_id', $shop)->value('counter_price_list_id') === $id) {
            throw ValidationException::withMessages(['active' => 'This is the counter default. Choose another counter default first.']);
        }
        DB::table('ra_price_lists')->where('id', $id)->where('ra_shop_id', $shop)->update($data + ['updated_at' => now()]);
        $this->audit($request, $shop, 'price_list.updated', ['price_list_id' => $id, 'before' => ['name' => $list->name, 'basis' => $list->basis, 'adjust_bps' => (int) $list->adjust_bps, 'active' => (bool) $list->active]] + $data);
        return redirect()->route('ra.price-lists.index', ['list' => $id])->with('message', 'Price list saved. Past invoices keep the prices they were charged.');
    }

    /** Set or clear one product's own price on a list, by SKU. */
    public function item(Request $request, int $id)
    {
        $shop = $this->staff($request);
        $list = $this->list($shop, $id);
        $data = $request->validate(['sku' => 'required|string|max:100', 'price' => ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/']]);
        $product = DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', trim($data['sku']))->first();
        if (!$product) throw ValidationException::withMessages(['sku' => 'No product with this SKU in your shop.']);
        if (($data['price'] ?? null) === null || $data['price'] === '') {
            DB::table('ra_price_list_items')->where('price_list_id', $list->id)->where('ra_product_id', $product->id)->delete();
            $msg = 'Own price removed: '.$product->name.' now follows the list rule.';
        } else {
            [$pounds, $pence] = array_pad(explode('.', $data['price']), 2, '0');
            $value = (int) $pounds * 100 + (int) str_pad(substr($pence, 0, 2), 2, '0');
            if ($value < 1) throw ValidationException::withMessages(['price' => 'Enter a price above £0.']);
            DB::table('ra_price_list_items')->upsert([['price_list_id' => $list->id, 'ra_shop_id' => $shop, 'ra_product_id' => $product->id, 'price_pence' => $value, 'created_at' => now(), 'updated_at' => now()]],
                ['price_list_id', 'ra_product_id'], ['price_pence', 'updated_at']);
            $msg = $product->name.' is £'.number_format($value / 100, 2).' on “'.$list->name.'”.';
        }
        $this->audit($request, $shop, 'price_list.item_set', ['price_list_id' => $list->id, 'product_id' => $product->id, 'price' => $data['price'] ?? null]);
        return redirect()->route('ra.price-lists.index', ['list' => $list->id])->with('message', $msg);
    }

    public function counterDefault(Request $request)
    {
        $shop = $this->staff($request);
        $data = $request->validate(['price_list_id' => 'nullable|integer|min:1']);
        $id = $data['price_list_id'] ?? null;
        if ($id && !RaPriceLists::find($shop, (int) $id)) throw ValidationException::withMessages(['price_list_id' => 'Choose an active price list.']);
        DB::table('ra_shop_trade_settings')->upsert([['ra_shop_id' => $shop, 'counter_price_list_id' => $id, 'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]],
            ['ra_shop_id'], ['counter_price_list_id', 'updated_by', 'updated_at']);
        $this->audit($request, $shop, 'price_list.counter_default', ['price_list_id' => $id]);
        return redirect()->route('ra.price-lists.index')->with('message', $id ? 'Counter default saved. Walk-ins and customers without a list now get this list.' : 'Counter default cleared. Walk-ins get the retail price.');
    }

    public function assign(Request $request, int $customer)
    {
        $shop = $this->staff($request);
        $data = $request->validate(['price_list_id' => 'nullable|integer|min:1']);
        abort_unless(DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->exists(), 404);
        $id = $data['price_list_id'] ?? null;
        if ($id && !RaPriceLists::find($shop, (int) $id)) throw ValidationException::withMessages(['price_list_id' => 'Choose an active price list.']);
        DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->update(['price_list_id' => $id, 'updated_at' => now()]);
        $this->audit($request, $shop, 'customer.price_list_assigned', ['customer_id' => $customer, 'price_list_id' => $id]);
        return back()->with('message', $id ? 'Price list saved for this customer.' : 'Price list removed. This customer gets the counter default.');
    }

    /** App prices only for approved trade accounts (shop setting, off by default). */
    public function appPrices(Request $request)
    {
        $shop = $this->staff($request);
        $on = $request->boolean('app_prices_trade_only');
        DB::table('ra_shop_trade_settings')->upsert([['ra_shop_id' => $shop, 'app_prices_trade_only' => $on, 'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]],
            ['ra_shop_id'], ['app_prices_trade_only', 'updated_by', 'updated_at']);
        $this->audit($request, $shop, 'price_list.app_prices_trade_only', ['enabled' => $on]);
        return redirect()->route('ra.price-lists.index')->with('message', $on ? 'App prices are now shown only to approved, signed-in trade accounts. Everyone else sees the website price.' : 'App prices are shown to every app customer again.');
    }

    /** Who sees trade prices on all of this shop's websites. Ordering still needs an account until guest checkout is approved. */
    public function websitePrices(Request $request)
    {
        $shop = $this->staff($request);
        abort_unless(\Illuminate\Support\Facades\Schema::hasColumn('ra_shop_trade_settings', 'website_price_access'), 404);
        $data = $request->validate(['website_price_access' => ['required', Rule::in(array_keys(\App\Services\RaTradeBuyers::PRICE_ACCESS))]]);
        DB::table('ra_shop_trade_settings')->upsert([['ra_shop_id' => $shop, 'website_price_access' => $data['website_price_access'], 'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]],
            ['ra_shop_id'], ['website_price_access', 'updated_by', 'updated_at']);
        $this->audit($request, $shop, 'price_list.website_price_access', ['mode' => $data['website_price_access']]);
        $msg = 'Saved. Your websites now show trade prices to: '.\App\Services\RaTradeBuyers::PRICE_ACCESS[$data['website_price_access']].'.';
        if ($request->input('back') === 'spt-website' && \Illuminate\Support\Facades\Route::has('ra.spt.website')) return redirect()->route('ra.spt.website')->with('spt_ok', $msg);
        return redirect()->route('ra.price-lists.index')->with('message', $msg);
    }

    public function approveBuyer(Request $request)
    {
        $shop = $this->staff($request);
        $data = $request->validate(['email' => 'required|email|max:190']);
        $account = DB::table('ra_storefront_accounts')->where('ra_shop_id', $shop)->where('email', strtolower(trim($data['email'])))->whereNotNull('verified_at')->first();
        if (!$account) throw ValidationException::withMessages(['email' => 'No verified customer account with this email. Ask the customer to sign in to your website or app first.']);
        DB::table('ra_trade_buyer_accounts')->upsert([['ra_shop_id' => $shop, 'storefront_account_id' => $account->id, 'status' => 'approved', 'approved_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]],
            ['ra_shop_id', 'storefront_account_id'], ['status', 'approved_by', 'updated_at']);
        $this->audit($request, $shop, 'trade_buyer.approved', ['storefront_account_id' => $account->id]);
        return redirect()->route('ra.price-lists.index')->with('message', $account->email.' can now see app prices when signed in.');
    }

    public function revokeBuyer(Request $request, int $id)
    {
        $shop = $this->staff($request);
        $n = DB::table('ra_trade_buyer_accounts')->where('ra_shop_id', $shop)->where('id', $id)->update(['status' => 'revoked', 'updated_at' => now()]);
        abort_unless($n, 404);
        $this->audit($request, $shop, 'trade_buyer.revoked', ['trade_buyer_id' => $id]);
        return redirect()->route('ra.price-lists.index')->with('message', 'Trade access removed. This account now sees website prices.');
    }

    /** Counter screen: which list applies and the unit prices for the products in view. */
    public function quote(Request $request)
    {
        $shop = $this->staff($request, ['owner', 'manager', 'cashier']);
        $data = $request->validate(['customer_id' => 'nullable|integer|min:1', 'price_list_id' => 'nullable|integer|min:1',
            'product_ids' => 'required|array|max:3000', 'product_ids.*' => 'integer|min:1']);
        if (!empty($data['price_list_id']) && !in_array($request->user()->ra_role, RaPriceLists::MANAGERS, true)) abort(403, 'Only an owner or manager can choose a price list for a sale.');
        $customer = !empty($data['customer_id']) ? (int) $data['customer_id'] : null;
        if ($customer && !DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->exists()) abort(404);
        $r = RaPriceLists::resolve($shop, $customer, !empty($data['price_list_id']) ? (int) $data['price_list_id'] : null);
        $products = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', array_unique($data['product_ids']))->get();
        return response()->json([
            'list' => $r['list'] ? ['id' => (int) $r['list']->id, 'name' => $r['list']->name] : null,
            'source' => $r['source'],
            'prices' => (object) RaPriceLists::prices($shop, $r['list'], $products),
        ]);
    }
}
