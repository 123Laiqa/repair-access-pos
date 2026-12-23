<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Services\Till\RaTillExtras as X;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Quick items, bills, unlocks, special orders and repair payments at the till, and the list of jobs they leave to do. */
class RaTillExtrasController extends Controller
{
    private const MONEY = ['regex:/^\d{1,6}(\.\d{1,2})?$/'];

    public function __construct(private RaGiftCards $access) {}

    private function actor(Request $r, array $roles = ['owner', 'manager', 'cashier']): array
    {
        [$shop, $ids] = $this->access->actor($r->user(), $roles);
        abort_unless(X::enabled($shop), 403, 'Till extras are switched off for this shop.');
        return [$shop, $ids->all()];
    }

    private static function p(mixed $v): int
    {
        return (int) round(((float) $v) * 100);
    }

    private function log(Request $r, int $shop, string $what, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $r->user()->id, 'action' => $what, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Puts one line in the basket. Nothing is sold until the sale is completed. */
    public function add(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $d = $r->validate(['branch_id' => ['required', 'integer', Rule::in($branches)], 'kind' => 'required|in:quick,bill,unlock,order,repair', 'preset' => 'nullable|integer', 'name' => 'required_if:kind,order|nullable|string|max:80',
            'price' => ['required_unless:kind,quick', 'nullable', ...self::MONEY], 'vat' => 'nullable|in:0,2000', 'cost' => ['nullable', ...self::MONEY], 'provider' => 'required_if:kind,bill|nullable|string|max:60', 'account' => 'required_if:kind,bill|nullable|string|max:60',
            'fee' => ['nullable', ...self::MONEY], 'device' => 'required_if:kind,unlock|nullable|string|max:60', 'imei' => 'required_if:kind,unlock|nullable|string|max:20', 'network' => 'nullable|string|max:40',
            'supplier' => 'nullable|string|max:80', 'expected' => 'nullable|date_format:Y-m-d|after_or_equal:today', 'repair' => 'required_if:kind,repair|nullable|string|max:120'],
            ['branch_id.in' => 'Choose your branch first.', 'price.required_unless' => 'Enter the amount.', 'price.regex' => 'Enter an amount like 12.50.', 'cost.regex' => 'Enter an amount like 12.50.', 'fee.regex' => 'Enter an amount like 1.50.',
                'name.required_if' => 'Say what to order.', 'provider.required_if' => 'Enter who the bill is for.', 'account.required_if' => 'Enter the account or reference number.', 'device.required_if' => 'Enter the phone model.', 'imei.required_if' => 'Enter the IMEI.']);
        $branch = (int) $d['branch_id'];
        $kind = $d['kind'];
        $price = self::p($d['price'] ?? 0);
        $vat = (int) ($d['vat'] ?? 2000);
        $cost = in_array($r->user()->ra_role, ['owner', 'manager'], true) ? self::p($d['cost'] ?? 0) : 0;
        $extra = fn (...$a) => X::add($shop, $branch, (int) $r->user()->id, ...$a);
        $customer = null;
        $out = [];
        if ($kind === 'quick') {
            $preset = !empty($d['preset']) ? X::quickItems($shop)->firstWhere('id', (int) $d['preset']) : null;
            abort_if(!empty($d['preset']) && !$preset, 404);
            if ($preset) { $vat = (int) $preset->vat_bps; $cost = (int) $preset->cost_pence; if ($preset->price_pence !== null) $price = (int) $preset->price_pence; }
            $name = $preset->name ?? trim((string) ($d['name'] ?? ''));
            if ($name === '') throw ValidationException::withMessages(['name' => 'Give the item a name.']);
            if ($price < 1) throw ValidationException::withMessages(['price' => 'Enter the price.']);
            $out[] = $extra('quick', $name, $price, $cost, $vat);
        } elseif ($price < 1) {
            throw ValidationException::withMessages(['price' => 'Enter the amount.']);
        } elseif ($kind === 'bill') {
            $info = ['provider' => trim($d['provider']), 'account' => trim($d['account'])];
            // The bill itself is passed on, so it carries no VAT and its cost is the same amount. The shop's fee is a normal sale.
            $out[] = $extra('bill', 'Bill payment: '.$info['provider'].', ref '.$info['account'], $price, $price, 0, $info);
            if (self::p($d['fee'] ?? 0) > 0) $out[] = $extra('fee', 'Bill payment fee: '.$info['provider'], self::p($d['fee']), 0, 2000);
        } elseif ($kind === 'unlock') {
            $imei = preg_replace('/\D/', '', $d['imei']);
            if (!self::imei($imei)) throw ValidationException::withMessages(['imei' => 'That is not a full IMEI. It has 15 digits; dial *#06# on the phone to see it.']);
            $out[] = $extra('unlock', 'Unlock '.trim($d['device']).', IMEI '.$imei, $price, $cost, $vat, array_filter(['device' => trim($d['device']), 'imei' => $imei, 'network' => trim((string) ($d['network'] ?? '')), 'supplier' => trim((string) ($d['supplier'] ?? ''))]));
        } elseif ($kind === 'order') {
            $out[] = $extra('order', 'Special order: '.trim($d['name']), $price, $cost, $vat, array_filter(['item' => trim($d['name']), 'supplier' => trim((string) ($d['supplier'] ?? '')), 'expected' => $d['expected'] ?? null]));
        } else {
            [$t, $due] = $this->repairFor($shop, [$branch], (string) $d['repair']);
            if ($price > $due) throw ValidationException::withMessages(['price' => 'Only £'.number_format($due / 100, 2).' is left to pay on this repair.']);
            $part = $price < $due ? ' (part payment)' : '';
            $out[] = $extra('repair', 'Repair #RA-R'.$t->id.': '.trim($t->device_brand.' '.$t->device_model).$part, $price, 0, 2000, [], (int) $t->id);
            $customer = DB::table('ra_customers')->where('id', $t->ra_customer_id)->where('ra_shop_id', $shop)->first(['id', 'name', 'phone']);
        }
        return response()->json(['items' => array_map(fn ($e) => ['id' => -(int) $e->id, 'name' => $e->name, 'sku' => X::KINDS[$e->kind][1], 'price' => (int) $e->price_pence, 'max' => $e->kind === 'quick' ? 100 : 1], $out), 'customer' => $customer]);
    }

    private static function imei(string $n): bool
    {
        if (!preg_match('/^\d{15}$/D', $n)) return false;
        $sum = 0;
        foreach (str_split($n) as $i => $c) { $v = (int) $c * ($i % 2 ? 2 : 1); $sum += $v > 9 ? $v - 9 : $v; }
        return $sum % 10 === 0 && (int) $n > 0;
    }

    private function repairFor(int $shop, array $branches, string $q): array
    {
        abort_unless(RaShopFeatures::allows($shop, 'retail-repairs'), 403);
        $t = X::findRepair($shop, $branches, $q);
        if (!$t) throw ValidationException::withMessages(['repair' => 'No repair with that number at this branch.']);
        if ($why = X::repairProblem($t)) throw ValidationException::withMessages(['repair' => $why]);
        return [$t, X::repairDue($t)];
    }

    public function repair(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $d = $r->validate(['q' => 'required|string|max:120', 'branch_id' => ['required', 'integer', Rule::in($branches)]], ['branch_id.in' => 'Choose your branch first.']);
        [$t, $due] = $this->repairFor($shop, [(int) $d['branch_id']], $d['q']);
        return response()->json(['id' => (int) $t->id, 'title' => '#RA-R'.$t->id.', '.trim($t->device_brand.' '.$t->device_model), 'fault' => $t->fault, 'status' => ucfirst(str_replace('_', ' ', $t->status)),
            'customer' => DB::table('ra_customers')->where('id', $t->ra_customer_id)->value('name'), 'price' => number_format($t->quote_pence / 100, 2, '.', ''), 'due' => number_format($due / 100, 2, '.', ''),
            'deposit' => ($dep = $due === (int) $t->quote_pence ? \App\Services\Staff\RaAccountTools::deposit($shop, (int) $t->quote_pence, $due) : 0) && $dep < $due ? number_format($dep / 100, 2, '.', '') : null]);
    }

    public function jobs(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $kind = isset(X::JOBS[$r->query('kind')]) ? $r->query('kind') : null;
        $all = $r->query('show') === 'all';
        $rows = DB::table('ra_till_extras as x')->join('ra_sales as s', 's.id', '=', 'x.ra_sale_id')->join('ra_branches as b', 'b.id', '=', 'x.ra_branch_id')->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')->leftJoin('users as u', 'u.id', '=', 'x.status_by')
            ->where('x.ra_shop_id', $shop)->whereIn('x.ra_branch_id', $branches)->whereIn('x.kind', $kind ? [$kind] : array_keys(X::JOBS))->where('x.status', '!=', 'open')
            ->when(!$all, fn ($q) => $q->whereNotIn('x.status', ['done', 'failed']))->orderByDesc('x.id')
            ->select('x.*', 's.created_at as sold_at', 'b.name as branch', 'c.name as customer', 'c.phone', 'u.name as by_name')
            ->selectRaw("(select count(*) from ra_sale_refunds f where f.ra_sale_id = x.ra_sale_id and f.status = 'completed') as refunds")->paginate(40)->withQueryString();
        return view('ra.till.jobs', ['rows' => $rows, 'kind' => $kind, 'all' => $all, 'manyBranches' => count($branches) > 1]);
    }

    public function updateJob(Request $r, int $extra)
    {
        [$shop, $branches] = $this->actor($r);
        $x = DB::table('ra_till_extras')->where('id', $extra)->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('kind', array_keys(X::JOBS))->where('status', '!=', 'open')->first() ?? abort(404);
        $d = $r->validate(['status' => ['required', Rule::in(array_keys(X::JOBS[$x->kind]))], 'note' => 'nullable|string|max:300']);
        DB::table('ra_till_extras')->where('id', $x->id)->update(['status' => $d['status'], 'note' => trim((string) ($d['note'] ?? '')) ?: null, 'status_by' => $r->user()->id, 'status_at' => now(), 'updated_at' => now()]);
        if ($d['status'] !== $x->status) $this->log($r, $shop, 'till_job.updated', ['id' => $x->id, 'kind' => $x->kind, 'from' => $x->status, 'to' => $d['status'], 'sale_id' => $x->ra_sale_id]);
        $say = X::KINDS[$x->kind][0].' saved as '.lcfirst(X::JOBS[$x->kind][$d['status']]).'.';
        if ($d['status'] === 'failed') $say .= ' If the customer is due their money back, refund it from the receipt.';
        return back()->with('message', $say);
    }

    public function quickItems(Request $r)
    {
        [$shop] = $this->actor($r, ['owner', 'manager']);
        return view('ra.till.quick_items', ['rows' => X::quickItems($shop, true)]);
    }

    public function saveQuick(Request $r, ?int $item = null)
    {
        [$shop] = $this->actor($r, ['owner', 'manager']);
        $d = $r->validate(['name' => 'required|string|max:80', 'price' => ['nullable', ...self::MONEY], 'cost' => ['nullable', ...self::MONEY], 'vat' => 'required|in:0,2000', 'active' => 'nullable|boolean'],
            ['name.required' => 'Give the item a name.', 'price.regex' => 'Enter a price like 5 or 4.99.', 'cost.regex' => 'Enter a cost like 5 or 4.99.']);
        $q = DB::table('ra_till_quick_items')->where('ra_shop_id', $shop);
        $row = ['name' => trim($d['name']), 'price_pence' => self::p($d['price'] ?? 0) ?: null, 'cost_pence' => self::p($d['cost'] ?? 0), 'vat_bps' => (int) $d['vat'], 'updated_at' => now()];
        if ($item) {
            abort_unless((clone $q)->where('id', $item)->exists(), 404);
            $q->where('id', $item)->update($row + ['active' => $r->boolean('active')]);
        } else {
            if ((clone $q)->count() >= 60) throw ValidationException::withMessages(['name' => 'You can have up to 60 quick items.']);
            $item = DB::table('ra_till_quick_items')->insertGetId($row + ['ra_shop_id' => $shop, 'active' => true, 'position' => (int) (clone $q)->max('position') + 1, 'created_at' => now()]);
        }
        $this->log($r, $shop, 'quick_item.saved', ['id' => $item, 'price_pence' => $row['price_pence']]);
        return back()->with('message', $row['name'].' saved.');
    }

    public function removeQuick(Request $r, int $item)
    {
        [$shop] = $this->actor($r, ['owner', 'manager']);
        abort_unless(DB::table('ra_till_quick_items')->where('ra_shop_id', $shop)->where('id', $item)->delete(), 404);
        $this->log($r, $shop, 'quick_item.removed', ['id' => $item]);
        return back()->with('message', 'Quick item removed. Past receipts keep it.');
    }
}
