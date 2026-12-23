<?php

namespace App\Http\Controllers;

use App\Services\Customers\RaCustomerGroups as G;
use App\Services\RaCustomerRecords;
use App\Services\RaGiftCards;
use App\Services\RaPriceLists;
use App\Support\RaRetailMoney;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Customer groups, filling them from the customer list, and downloading that list. Owners and managers. */
class RaCustomerGroupsController extends Controller
{
    public function __construct(private RaGiftCards $access) {}

    private function shop(Request $r): int
    {
        [$shop] = $this->access->actor($r->user(), ['owner', 'manager']);
        abort_unless(G::enabled($shop), 403, 'Customer groups are switched off for this shop.');
        return $shop;
    }

    public function index(Request $r, ?int $id = null)
    {
        $shop = $this->shop($r);
        $groups = G::all($shop, false);
        $edit = $id ? $groups->firstWhere('id', $id) : null;
        abort_if($id && !$edit, 404);
        $lists = RaPriceLists::lists($shop, false)->keyBy('id');
        $payers = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereIn('id', $groups->pluck('bill_to_customer_id')->filter())->pluck('name', 'id');
        $counts = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->whereNotNull('ra_customer_group_id')->groupBy('ra_customer_group_id')->selectRaw('ra_customer_group_id g, COUNT(*) n')->pluck('n', 'g');
        $categories = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', true)->whereNotNull('category')->where('category', '!=', '')->groupBy('category')->orderByRaw('COUNT(*) DESC')->limit(60)->pluck('category')
            ->unique(fn ($c) => mb_strtolower(trim($c)))->take(30)->sort()->values();
        return view('ra.customer-tools.groups', compact('groups', 'edit', 'lists', 'counts', 'categories', 'payers') + ['terms' => config('ra_trade_credit.terms', [7, 14, 30, 60]), 'credit' => app(\App\Services\RaTradeCredit::class)->enabled($shop)]);
    }

    public function save(Request $r, ?int $id = null)
    {
        $shop = $this->shop($r);
        if ($r->exists('limit') && trim((string) $r->input('limit')) === '') $r->request->remove('limit');
        RaRetailMoney::penceInput($r, 'limit_pence', 'limit');
        $d = $r->validate(['name' => 'required|string|max:60', 'prices' => 'required|in:none,discount,list', 'price_list_id' => 'nullable|integer', 'percent' => 'nullable|numeric|min:0|max:90',
            'category' => 'nullable|array|max:40', 'category.*' => 'nullable|numeric|min:0|max:90', 'terms_days' => 'nullable|integer|in:'.implode(',', config('ra_trade_credit.terms', [7, 14, 30, 60])),
            'limit_pence' => 'nullable|integer|min:0|max:'.(int) config('ra_trade_credit.max_limit_pence', 100000000), 'bill_to_customer_id' => 'nullable|integer', 'active' => 'nullable|boolean'],
            ['category.*.max' => 'A discount can be up to 90%.', 'category.*.min' => 'A discount can’t be less than 0%.']);
        $d['active'] = $id ? $r->boolean('active') : true;
        // Categories are matched without capitals.
        $cat = [];
        foreach ($d['category'] ?? [] as $k => $v) $cat[mb_strtolower(trim((string) $k))] = $v;
        G::save($shop, $id, ['category' => $cat] + $d, (int) $r->user()->id);
        return redirect()->route('ra.customer-groups')->with('message', 'Saved.');
    }

    /** One customer from their record, or everyone the list is showing. */
    public function assign(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['to' => 'nullable|integer', 'customer' => 'nullable|integer', 'expect' => 'required_without:customer|nullable|integer|min:1', 'q' => 'nullable|string|max:160'] + G::rules());
        $to = (int) ($d['to'] ?? 0) ?: null;
        if (!empty($d['customer'])) {
            abort_unless(DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $d['customer'])->exists(), 404);
            G::assign($shop, [(int) $d['customer']], $to, (int) $r->user()->id);
            return back()->with('message', $to ? 'Added to the group.' : 'Taken out of the group.');
        }
        $ids = self::listed($shop, $d)->orderBy('ra_customers.id')->limit(5001)->pluck('ra_customers.id')->all();
        // The number they saw is the number that changes.
        if (count($ids) !== (int) $d['expect']) return back()->withErrors(['to' => 'The list has changed since you opened it. Check it and try again.']);
        if (count($ids) > 5000) return back()->withErrors(['to' => 'That is more than 5,000 customers. Narrow the list first.']);
        $n = G::assign($shop, $ids, $to, (int) $r->user()->id);
        return back()->with('message', $n.' '.($n === 1 ? 'customer' : 'customers').($to ? ' added to the group.' : ' taken out of their group.'));
    }

    /** The same people the customer list shows for these filters. */
    public static function listed(int $shop, array $f)
    {
        $q = G::filter(DB::table('ra_customers')->where('ra_customers.ra_shop_id', $shop)->whereNull('ra_customers.merged_into_id'), $shop, $f);
        if (($s = trim((string) ($f['q'] ?? ''))) !== '') $q->where(fn ($w) => $w->where('name', 'like', '%'.$s.'%')->orWhere('phone', 'like', '%'.$s.'%')->orWhere('email', 'like', '%'.$s.'%'));
        return $q;
    }

    public function export(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['q' => 'nullable|string|max:160'] + G::rules());
        $names = G::all($shop, false)->pluck('name', 'id');
        $q = self::listed($shop, $d)->orderBy('ra_customers.id');
        G::audit($shop, (int) $r->user()->id, 'customers.exported', ['customers' => (clone $q)->count(), 'filters' => array_filter($d)]);
        return response()->streamDownload(function () use ($q, $names) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Customer', 'Name', 'Phone', 'Email', 'Address', 'Group', 'Found us through', 'Added'], ',', '"', '');
            foreach ($q->lazy(500) as $c) fputcsv($out, array_map([self::class, 'cell'], [$c->id, $c->name, $c->phone, $c->email, $c->address ?? '', $names[$c->ra_customer_group_id] ?? '',
                !empty($c->first_source) ? RaCustomerRecords::sourceLabel($c->first_source) : '', substr((string) $c->created_at, 0, 10)]), ',', '"', '');
            fclose($out);
        }, 'customers-'.now('Europe/London')->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** A spreadsheet must not run text as a formula. A phone number such as +44 7700 stays readable. */
    public static function cell(mixed $v): string
    {
        $v = (string) $v;
        return preg_match('/^\s*[=+\-@\t\r]/', $v) && !preg_match('/^[+\-]?[\d\s.()]+$/', $v) ? "'".$v : $v;
    }
}
