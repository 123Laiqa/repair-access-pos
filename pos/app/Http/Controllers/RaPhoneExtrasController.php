<?php

namespace App\Http\Controllers;

use App\Services\Phones\{Accounts, Currency, Invoices, MonthlyCosts, PhoneAsk, PhoneChecks, PhoneDrafts, PhoneMoves, PhoneNames, PhonePdf, PhoneSale, PhoneReports, PhoneReturns, PhoneRules, PhoneSheet, PhoneStock, PhoneTrade as T, PhoneList, Words};
use App\Services\Switching\RaSwitchImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Saved sales, trade-ins, corrections, orders from a file, monthly costs, visits, questions, checks and the owner's settings. */
class RaPhoneExtrasController extends RaPhoneTradeController
{
    /** English or Spanish, for the person signed in only. */
    public function language(Request $r)
    {
        $this->who($r);
        abort_unless(Words::on(), 404);
        Words::choose((int) $r->user()->id, $r->validate(['language' => 'required|in:en,es'])['language']);
        return back();
    }

    protected function who(Request $r): array
    {
        [$shop, $branches] = parent::who($r);
        abort_unless(PhoneRules::on() && Accounts::on($shop), 404);
        Accounts::sync($shop);
        return [$shop, $branches];
    }

    private function ids($branches): array
    {
        return $branches->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    // ---------------------------------------------------------------- settings, owner only

    public function settings(Request $r)
    {
        [$shop] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403, 'Only the owner can open this.');
        $off = DB::table('ra_phone_people')->where('ra_shop_id', $shop)->pluck('off', 'user_id')->map(fn ($v) => (array) json_decode($v, true));
        $rules = PhoneRules::shop($shop);
        return view('ra.phones.settings', ['first' => $rules['customer'] ? DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $rules['customer'])->first(['id', 'name', 'phone']) : null, 'customers' => DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->whereNotIn('id', \App\Services\Phones\Accounts::gone($shop, 'ra_customer_id'))->orderBy('name')->limit(5000)->get(['id', 'name', 'phone']), 'sizes' => \App\Services\RaLabels::layouts($shop), 'rules' => $rules, 'people' => DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'manager')->where('ra_status', 'active')->orderBy('name')->get(['id', 'name']), 'off' => $off]);
    }

    public function settingsSave(Request $r)
    {
        [$shop] = $this->who($r);
        abort_unless($r->user()->ra_role === 'owner', 403, 'Only the owner can change this.');
        $check = ['sale_type' => 'required|in:'.implode(',', T::SALE_TYPES), 'visit_days' => 'required|integer|min:1|max:365', 'may' => 'nullable|array', 'may.*' => 'array', 'labels' => 'nullable|in:yes,no', 'label_size' => 'nullable|in:'.implode(',', array_keys(\App\Services\RaLabels::layouts($shop)))];
        foreach (PhoneRules::CHOICES as $k => $c) $check[$k] = 'required|in:'.implode(',', array_keys($c[1]));
        foreach (PhoneRules::MORE as $k => $c) $check[$k] = 'nullable|in:'.implode(',', array_filter(array_keys($c[1])));
        $check += ['customer' => 'nullable|string|max:300', 'country' => 'nullable|string|max:60'];
        $d = $r->validate($check);
        $off = $own = [];
        if ($r->has('role')) {
            $x = $r->validate(['role' => 'array|max:6', 'role.*.name' => 'nullable|string|max:40', 'role.*.may' => 'nullable|array', 'role_of' => 'nullable|array', 'role_of.*' => 'nullable|integer|min:0|max:5']);
            foreach (array_values($x['role']) as $n => $role) $own['roles'][$n] = ['name' => T::clean($role['name'] ?? '', 40) ?: 'Role '.($n + 1), 'off' => array_values(array_diff(array_keys(PhoneRules::TICKS), array_keys($role['may'] ?? [])))];
        }
        foreach (DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'manager')->pluck('id') as $id) $off[$id] = array_values(array_diff(array_keys(PhoneRules::TICKS), array_keys($d['may'][$id] ?? [])));
        // Somebody with a role gets what the role may do.
        if (isset($own['roles'])) { $own['role_of'] = []; foreach ($x['role_of'] ?? [] as $id => $n) if ($n !== null && isset($off[$id], $own['roles'][(int) $n])) { $own['role_of'][(int) $id] = (int) $n; $off[$id] = $own['roles'][(int) $n]['off']; } }
        if ($r->has('trade_place')) $own['trade_place'] = (string) ($d['trade_place'] ?? '');
        if ($r->has('country')) $own['country'] = T::clean($d['country'] ?? '', 60);
        if ($r->has('customer')) {
            $c = trim((string) ($d['customer'] ?? ''));
            if ($c !== '' && (!preg_match('/#(\d+)$/', $c, $m) || !DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->where('id', (int) $m[1])->exists())) T::no('Pick the customer from the list, or leave it empty.', 'customer');
            $own['customer'] = $c === '' ? 0 : (int) $m[1];
        }
        PhoneRules::save($shop, (int) $r->user()->id, $own + ['visit_days' => (int) $d['visit_days']] + array_filter($d, fn ($v) => $v !== null) + PhoneRules::shop($shop), $off);
        return back()->with('message', 'Saved.');
    }

    // ---------------------------------------------------------------- saved sales

    public function draftSave(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $max = (int) config('ra_phone_trade.max_sell');
        $d = $r->validate(['branch_id' => 'required|integer', 'id' => 'nullable|integer', 'customer_id' => 'nullable|integer', 'sale_type' => 'nullable|in:'.implode(',', T::SALE_TYPES), 'note' => 'nullable|string|max:1000', 'sold_on' => 'nullable|date_format:Y-m-d', 'lines' => 'present|array|max:'.$max,
            'lines.*.s' => 'nullable|string|max:120', 'lines.*.i' => 'nullable|integer|min:1', 'lines.*.n' => 'nullable|string|max:250', 'lines.*.q' => 'nullable|integer|min:1|max:10000', 'lines.*.p' => 'nullable|string|max:20', 'lines.*.t' => 'nullable|string|max:12',
            'discount' => 'nullable|string|max:20', 'discount_type' => 'nullable|in:pounds,percent', 'charge' => 'nullable|string|max:20', 'own' => 'nullable|array|max:2', 'own.*' => 'in:bank,terms', 'own_bank' => 'nullable|string|max:2000', 'own_terms' => 'nullable|string|max:5000', 'charge_name' => 'nullable|string|max:100', 'order_id' => 'nullable|integer'] + Currency::FIELDS);
        return response()->json(['id' => PhoneDrafts::save($shop, $this->at($r, $branches), (int) $r->user()->id, (int) ($d['id'] ?? 0) ?: null, (int) ($d['customer_id'] ?? 0) ?: null, $d)]);
    }

    public function drafts(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        return view('ra.phones.drafts', ['drafts' => PhoneDrafts::all($shop, $this->ids($branches))]);
    }

    public function draftPrint(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $d = PhoneDrafts::open($shop, $this->ids($branches), $id);
        $p = new PhonePdf('Draft. Not an invoice.', Words::paper($shop, $d['customer']));
        $p->text(40, 790, 'DRAFT', 26, true);
        $p->text(555, 794, (string) DB::table('ra_shops')->where('id', $shop)->value('name'), 12, true, 'r');
        $p->text(555, 778, now('Europe/London')->format('d M Y'), 9, false, 'r');
        $p->y = 752;
        if ($d['customer']) $p->para('For '.DB::table('ra_customers')->where('id', $d['customer'])->value('name'), 11, true);
        $p->para('This is not an invoice and not a receipt. Prices and stock can change until the sale is finished.', 9);
        $p->y -= 8;
        $sum = 0;
        $code = ($d['currency'] ?? '') ?: null;
        $p->table([['Item', 285], ['IMEI', 110], ['Quantity', 50, 'r'], ['Price', 70, 'r']], array_map(function ($l) use (&$sum, $code) { $sum += (int) $l['p'] * $l['q']; return [trim($l['name'].' '.($l['detail'] ?? '')), (string) ($l['s'] ?? ''), (string) $l['q'], $l['p'] === null ? '' : Currency::money((int) $l['p'], $code)]; }, $d['lines']));
        $p->y -= 6;
        $p->room(30);
        $p->text(555, $p->y, 'Total before discount or charges: '.Currency::money($sum, $code), 11, true, 'r');
        return response($p->out(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="draft-'.$id.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function draftDelete(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        DB::table('ra_phone_drafts')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $this->ids($branches))->where('id', $id)->delete();
        return back()->with('message', 'Draft removed. Stock was not touched.');
    }

    /** Phones or an accessory sold before anyone added them to stock: they go in here, then straight on the sale. */
    public function addPhone(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $branch = $this->at($r, $branches);
        $d = $r->validate(['key' => 'required|uuid', 'imei' => 'required_without:item|nullable|string|max:20000', 'make' => 'required_without:item|nullable|string|max:80', 'model' => 'required_without:item|nullable|string|max:120', 'capacity' => 'nullable|string|max:30', 'grade' => 'nullable|string|max:80', 'colour' => 'nullable|string|max:80', 'purchase' => 'nullable|string|max:20', 'supplier_id' => 'nullable|integer', 'type' => 'nullable|string|max:40',
            'sale' => 'nullable|string|max:20', 'info' => 'nullable|string|max:300', 'tax' => 'nullable|in:standard,margin', 'reference' => 'nullable|string|max:100', 'supplier_type' => 'nullable|in:'.implode(',', array_keys(PhoneStock::SUPPLIER_TYPES)), 'place' => 'nullable|string|max:20',
            'item' => 'nullable|string|max:200', 'quantity' => 'nullable|integer|min:1|max:10000', 'customer_id' => 'nullable|integer']);
        $in = ['supplier_id' => $d['supplier_id'] ?? null, 'received_on' => now('Europe/London')->format('Y-m-d'), 'note' => 'Added from a sale', 'request_key' => $d['key']];
        if (!empty($d['item'])) {
            abort_unless(Accounts::more(), 404);
            $b = PhoneStock::save($shop, $branch, (int) $r->user()->id, [], $in + ['items' => PhoneStock::things([['n' => $d['item'], 'q' => $d['quantity'] ?? 1, 'p' => $d['purchase'] ?? '', 's' => $d['sale'] ?? '']], 'what you paid')]);
            $line = PhoneSale::thing($shop, $branch, (int) DB::table('ra_phone_batch_items')->where('ra_phone_batch_id', $b->id)->value('ra_product_id'), $d['customer_id'] ?? null);
            return response()->json(['row' => $line ? $line + ['q' => min((int) ($d['quantity'] ?? 1), $line['max'])] : null]);
        }
        $row = array_diff_key(array_map('strval', array_intersect_key($d, PhoneStock::FIELDS)), ['quantity' => 1]) + ['tax' => 'standard'];
        $serials = PhoneStock::serials($d['imei']);
        if (count($serials) > ($max = (int) config('ra_phone_trade.max_sell'))) T::no("Add up to $max phones at a time.", 'imei');
        $spot = ($d['place'] ?? '') === '' || $d['place'] === 'in_stock' ? null : PhoneNames::place($shop, $d['place']);
        if (($d['place'] ?? 'in_stock') !== 'in_stock' && (!$spot || !$spot->sells)) T::no('Choose a place phones can be sold from.', 'place');
        $rows = array_map(fn ($s) => ['imei' => $s] + $row, $serials);
        $check = PhoneStock::check($shop, $rows);
        if ($check['problems'] && !DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->where('request_key', $d['key'])->exists()) T::no(implode("\n", array_map(fn ($x) => (count($serials) > 1 ? $x['imei'].': ' : '').$x['why'], array_filter($check['rows'], fn ($x) => $x['why'] !== ''))), 'imei');
        $extra = $row['tax'] === 'margin' ? ['reference' => $d['reference'] ?? '', 'supplier_type' => $d['supplier_type'] ?? ''] : [];
        DB::transaction(function () use ($shop, $branch, $r, $rows, $in, $extra, $spot, $serials) {
            PhoneStock::save($shop, $branch, (int) $r->user()->id, $rows, $in + $extra);
            if ($spot) foreach (DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('serial', $serials)->where('status', 'in_stock')->get() as $u) PhoneMoves::put($u, 'in_stock', (int) $r->user()->id, null, null, null, $spot->name);
        });
        $got = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('serial', $serials)->orderBy('id')->pluck('id', 'serial');
        return response()->json(['serial' => implode(' ', $serials), 'unit' => $got->implode(',')]);
    }

    // ---------------------------------------------------------------- correct a finished sale

    private function finished(Request $r, int $id): array
    {
        [$shop, $branches] = $this->who($r);
        $s = DB::table('ra_sales as s')->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $this->ids($branches))->where('s.id', $id)->first(['s.*', 'c.name as customer']) ?? abort(404);
        return [$shop, $branches, $s];
    }

    public function correct(Request $r, int $id)
    {
        [$shop, , $s] = $this->finished($r, $id);
        $lines = PhoneDrafts::phones($shop, $id);
        return view('ra.phones.correct', ['s' => $s, 'lines' => $lines, 'others' => DB::table('ra_sale_lines')->where('ra_sale_id', $id)->whereNull('ra_serial_unit_id')->count(), 'draft' => DB::table('ra_phone_drafts')->where('ra_shop_id', $shop)->where('corrects_sale_id', $id)->value('id')]);
    }

    public function correctSave(Request $r, int $id)
    {
        [$shop, $branches, $s] = $this->finished($r, $id);
        $d = $r->validate(['reason' => 'required|string|max:200', 'money' => 'required|in:'.implode(',', array_keys(PhoneReturns::MONEY)), 'request_key' => 'required|uuid']);
        $draft = PhoneDrafts::correct($r->user(), $shop, $this->ids($branches), (int) $s->id, $d);
        return redirect()->route('ra.phones.sale', ['draft' => $draft])->with('message', "The phones from sale #$id are back in stock and on this list. Change what was wrong, then take the payment.");
    }

    // ---------------------------------------------------------------- trade-in

    public function tradeIn(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $people = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->whereNotIn('id', \App\Services\Phones\Accounts::gone($shop, 'ra_customer_id'))->orderBy('name')->limit(5000)->get(['id', 'name', 'phone']);
        $known = [];
        foreach (['make', 'model', 'grade', 'capacity', 'colour'] as $c) $known[$c] = DB::table('ra_phone_products')->where('ra_shop_id', $shop)->whereNotNull($c)->distinct()->orderBy($c)->limit(400)->pluck($c);
        foreach (['make', 'model', 'grade'] as $c) $known[$c] = PhoneNames::offer($shop, $c, $known[$c]);
        // What was typed comes back after a mistake.
        $text = fn ($x) => array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) $x);
        $rows = array_values(array_filter(array_map(fn ($x) => $text($x) + ['imei' => '', 'type' => 'Phone', 'purchase' => ''], (array) old('rows', [])), fn ($x) => $x['imei'] !== ''));
        $sell = array_map(fn ($x) => ['s' => $x['s'] ?? '', 'i' => (int) ($x['i'] ?? 0), 'name' => $x['n'] ?? '', 'q' => max(1, (int) ($x['q'] ?? 1)), 'max' => max(1, (int) ($x['max'] ?? 1)), 'p' => $x['p'] ?? '0'], array_map($text, array_values((array) old('sell', []))));
        $more = Accounts::more();
        $items = $more ? array_values(array_filter(array_map(fn ($x) => array_intersect_key($text($x) + ['n' => '', 'q' => '1', 'p' => '', 's' => ''], array_flip(['n', 'q', 'p', 's'])), (array) old('items', [])), fn ($x) => $x['n'] !== '')) : [];
        $key = Str::isUuid($was = old('request_key')) ? $was : (string) Str::uuid();
        $S = \App\Services\RaSellerIds::class;
        // The seller's ID and signature are taken on this page, before Confirm. They wait under this form's own key.
        $id = $more && in_array($r->user()->ra_role, ['owner', 'manager'], true) && $S::on($shop) ? ['b' => (object) ['id' => $key, 'to' => 'ra.seller-new'], 'row' => $S::pending($shop, $key, (int) $r->user()->id), 'months' => $m = $S::months($shop), 'notice' => $S::words($shop, $m)] : null;
        return view('ra.phones.trade_in', ['branches' => $branches, 'people' => $people, 'vat' => T::vat($shop), 'banks' => Accounts::banks($shop), 'known' => $known, 'key' => $key, 'seller' => $id, 'more' => $more,
            'staff' => $more ? $this->staff($shop)->pluck('name', 'id') : collect(), 'things' => $more ? DB::table('ra_products')->where('ra_shop_id', $shop)->where('serialized', 0)->where('is_active', 1)->orderBy('name')->limit(3000)->get(['id', 'name']) : collect(),
            'set' => ['rows' => $rows, 'items' => $items, 'sell' => $sell, 'find' => route('ra.phones.sale.find'), 'csrf' => csrf_token()]]);
    }

    private function staff(int $shop)
    {
        return DB::table('users')->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);
    }

    /** Trade-ins already done. */
    public function tradeIns(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        abort_unless(Accounts::more(), 404);
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $ids = in_array($r->user()->ra_role, ['owner', 'manager'], true) && \App\Services\RaSellerIds::on($shop);
        $matched = \App\Services\Phones\OldWords::for($r->user());
        $payments = $matched && $r->user()->ra_role === 'owner';
        $rows = DB::table('ra_phone_batches as b')->leftJoin('ra_trade_accounts as a', fn ($j) => $j->on('a.ra_po_supplier_id', '=', 'b.ra_po_supplier_id')->on('a.ra_shop_id', '=', 'b.ra_shop_id'))->leftJoin('ra_customers as c', 'c.id', '=', 'a.ra_customer_id')->leftJoin('users as u', 'u.id', '=', 'b.created_by')->leftJoin('ra_branches as r', 'r.id', '=', 'b.ra_branch_id')
            ->when($ids, fn ($q) => $q->leftJoin('ra_seller_ids as s', fn ($j) => $j->on('s.ra_phone_batch_id', '=', 'b.id')->where('s.ra_shop_id', $shop))->addSelect(['s.notice_at', 's.notice_how']))->where('b.ra_shop_id', $shop)->whereIn('b.ra_branch_id', $this->ids($branches))->where('b.trade_in', 1)->when($d['from'] ?? null, fn ($q, $x) => $q->where('b.received_on', '>=', $x))->when($d['to'] ?? null, fn ($q, $x) => $q->where('b.received_on', '<=', $x))
            ->orderByDesc('b.id')->limit(PhoneList::MAX)->addSelect([...($payments ? ['b.request_key', 'b.ra_branch_id'] : []), 'b.id', 'b.received_on', 'b.unit_count', 'b.other_count', 'b.cost_pence', 'b.reference', 'a.id as account', 'c.name as seller', 'c.phone', 'u.name as person', 'r.name as branch'])->get();
        $cols = ['id' => ['Number'], 'on' => ['Date', 'day'], 'seller' => ['Seller'], 'phone' => ['Mobile']] + ($branches->count() > 1 ? ['branch' => ['Branch']] : []) + ['devices' => ['Devices', 'num'], 'other' => ['Accessories', 'num'], 'cost' => ['You gave', 'money'], 'note' => ['Note'], 'person' => ['User']] + ($ids ? ['kept' => ['Seller ID']] : []);
        $paid = $payments ? \App\Services\Phones\MatchedRecords::payouts($shop, $rows) : [];
        if ($payments) $cols['payout'] = ['Recorded payout'];
        if ($matched && $ids) $cols['notice'] = ['Seller ID notice'];
        $list = PhoneList::show($r, 'trade-ins', $cols, $rows->map(fn ($b) => [
            'payout' => $paid[$b->id] ?? 'Unavailable',
            'notice' => ($b->notice_at ?? null) && $b->notice_how === 'signed' ? 'Signed' : 'Unavailable',
            'id' => $b->id, 'on' => $b->received_on, 'seller' => $b->seller, 'phone' => $b->phone, 'branch' => $b->branch, 'devices' => (int) $b->unit_count, 'other' => (int) $b->other_count, 'cost' => (int) $b->cost_pence, 'note' => $b->reference, 'person' => $b->person, 'kept' => ($b->notice_at ?? null) ? ($b->notice_how === 'signed' ? 'Kept, signed' : 'Kept') : 'None',
            '_to' => array_filter(['id' => $u = route('ra.phones.delivery', $b->id), 'seller' => $b->account ? route('ra.accounts.show', $b->account) : null]), '_do' => array_values(array_filter([['View', $u, 'eye', []], ['Print on A4', $u.'?print=1', 'page', ['new' => 1]], ['Print labels', $u.'#labels', 'label', []], $ids && $b->account ? ['Seller ID', route('ra.seller-phones', $b->id), 'pen', []] : null]))]),
            ['choices' => ['from' => ['From', 'date', $d['from'] ?? ''], 'to' => ['To', 'date', $d['to'] ?? '']], 'sum' => ['devices', 'other', 'cost'], 'empty' => 'No trade-ins yet.']);
        return is_array($list) ? view('ra.phones.trade_ins', $list) : $list;
    }

    /** The accessories typed on a trade-in, checked. */
    private function things(int $shop, array $in): array
    {
        return PhoneStock::things($in);
    }

    public function tradeInSave(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $branch = $this->at($r, $branches);
        $d = $r->validate(['request_key' => 'required|uuid', 'customer' => 'required|string|max:300', 'rows' => (Accounts::more() ? 'nullable|required_without:items|array|max:50' : 'required|array|min:1|max:50'), 'rows.*.*' => 'nullable|string|max:120', 'tax' => 'nullable|in:margin,standard', 'reference' => 'nullable|string|max:100', 'then' => 'required|in:sale,pay,account', 'declared' => 'accepted', 'id_next' => 'nullable|boolean',
            'phone' => 'nullable|string|max:60', 'email' => 'nullable|email|max:190', 'address' => 'nullable|string|max:500', 'received_on' => 'nullable|date_format:Y-m-d|after:2010-01-01|before_or_equal:'.now('Europe/London')->format('Y-m-d'),
            'sell' => 'nullable|array|max:'.(int) config('ra_phone_trade.max_sell'), 'sell.*.s' => 'nullable|string|max:120', 'sell.*.i' => 'nullable|integer', 'sell.*.n' => 'nullable|string|max:250', 'sell.*.q' => 'nullable|integer|min:1|max:10000', 'sell.*.p' => 'nullable|string|max:20',
            'items' => 'nullable|array|max:50', 'items.*.n' => 'nullable|string|max:200', 'items.*.q' => 'nullable|integer|min:1|max:10000', 'items.*.p' => 'nullable|string|max:20', 'items.*.s' => 'nullable|string|max:20',
            'method' => 'nullable|in:split,'.implode(',', array_keys(Accounts::METHODS)), 'bank_account_id' => 'nullable|integer', 'less' => 'nullable|string|max:20', 'split' => 'nullable|array:cash,card,bank', 'split.*' => 'nullable|string|max:20'], ['customer.required' => 'Type the seller\'s name.', 'rows.required_without' => 'Add at least one device or accessory.', 'declared.accepted' => 'Tick that you checked the seller\'s ID.']);
        // A name picked from the list ends in its number. Anything else is somebody new.
        $customer = preg_match('/#(\d+)$/', trim($d['customer']), $m) ? (int) $m[1] : 0;
        if ($customer && !DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->where('id', $customer)->exists()) T::no('Pick the customer from the list.', 'customer');
        $rows = $put = $tech = [];
        $items = Accounts::more() ? $this->things($shop, $d['items'] ?? []) : [];
        $staff = Accounts::more() ? $this->staff($shop)->pluck('name', 'id') : collect();
        foreach ($d['rows'] ?? [] as $x) {
            $place = $x['place'] ?? ''; $who = (int) ($x['tech'] ?? 0);
            $x = array_map(fn ($v) => trim((string) $v), array_intersect_key($x, PhoneStock::FIELDS));
            if (implode('', array_diff_key($x, ['type' => 1])) !== '') { $rows[] = $x + ['tax' => $d['tax'] ?? 'standard']; if (in_array($place, ['qc', 'unprocessed'], true)) $put[$place][] = strtoupper($x['imei'] ?? ''); if ($place === 'technician') { if (!isset($staff[$who])) T::no('Choose which technician gets '.($x['imei'] ?? 'it').'. Nothing was saved.', 'rows'); $tech[$who][] = strtoupper($x['imei'] ?? ''); } }
        }
        if (!$rows && !$items) T::no('Add at least one device.', 'rows');
        // Something taken off the whole trade-in comes off what each device cost, so profit is right later.
        if ($less = T::pence($d['less'] ?? '', 'what you take off', 'less') ?? 0) {
            $cost = array_map(fn ($x) => T::pence($x['purchase'] ?? '', 'what you give', 'rows') ?? 0, $rows);
            if ($less >= array_sum($cost)) T::no('What you take off must be less than you give for the devices.', 'less');
            foreach (PhoneSale::spread($cost, $less) as $n => $c) if (trim((string) ($rows[$n]['purchase'] ?? '')) !== '') $rows[$n]['purchase'] = sprintf('%d.%02d', intdiv($c, 100), $c % 100);
        }
        $ways = [];
        if ($d['then'] === 'pay') {
            if (($d['method'] ?? 'cash') === 'split') foreach (Accounts::METHODS as $k => $word) if ($p = T::pence($d['split'][$k] ?? '', 'the '.mb_strtolower($word).' amount', 'method') ?? 0) $ways[$k] = $p;
            if (($d['method'] ?? '') === 'split' && !$ways) T::no('Type how much you paid each way.', 'method');
        }
        [$batch, $total, $pay, $customer, $draft] = DB::transaction(function () use ($r, $shop, $branch, $d, $customer, $rows, $put, $tech, $staff, $items, $ways, $less) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $was = DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->where('request_key', $d['request_key'])->first();
            if (!$customer && $was) $customer = (int) DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->where('ra_po_supplier_id', $was->ra_po_supplier_id)->value('ra_customer_id');
            if (!$customer) $customer = (int) DB::table('ra_trade_accounts')->where('id', Accounts::save((int) $r->user()->id, $shop, null, ['kind' => 'customer', 'name' => $d['customer']] + array_intersect_key($d, ['phone' => 1, 'email' => 1, 'address' => 1])))->value('ra_customer_id');
            $a = Accounts::forCustomer($shop, $customer) ?? abort(404);
            $a = DB::table('ra_trade_accounts')->where('id', $a->id)->lockForUpdate()->first();
            if (!$supplier = $a->ra_po_supplier_id) {
                $name = mb_substr((string) DB::table('ra_customers')->where('id', $customer)->value('name'), 0, 150);
                $supplier = DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $shop, 'name' => "$name (customer $customer)", 'created_at' => now(), 'updated_at' => now()]);
                DB::table('ra_trade_accounts')->where('id', $a->id)->update(['ra_po_supplier_id' => $supplier, 'updated_at' => now()]);
            }
            if (!$was && $rows) {
                $check = PhoneStock::check($shop, $rows);
                foreach ($check['rows'] as $n => $x) {
                    if ($x['why'] !== '') T::no('Device '.($n + 1).': '.$x['why'].' Nothing was saved.', 'rows');
                    if ($x['purchase'] === null) T::no('Device '.($n + 1).': Type what you give for it. Nothing was saved.', 'rows');
                }
            }
            $batch = PhoneStock::save($shop, $branch, (int) $r->user()->id, $rows, ['supplier_id' => $supplier, 'reference' => T::clean($d['reference'] ?? '', 100) ?: 'Trade-in '.now('Europe/London')->format('d M Y'), 'supplier_type' => 'private_individual', 'received_on' => $d['received_on'] ?? $was->received_on ?? now('Europe/London')->format('Y-m-d'), 'note' => 'Trade-in', 'request_key' => $d['request_key']] + ($items ? ['items' => $items] : []) + (Accounts::more() ? ['trade_in' => true] : []));
            $total = (int) $batch->cost_pence;
            if (array_sum($ways) > $total) T::no('You typed more than the '.T::money($total).' you give. Nothing was saved.', 'method');
            if ($d['then'] === 'pay' && $total) foreach ($ways ?: [$d['method'] ?? 'cash' => $total] as $way => $part) {
                $h = hash('sha256', $d['request_key'].'|pay'.($ways ? '|'.$way : ''));
                Accounts::money($r->user(), $shop, $branch, (int) $a->id, 'out', ['amount' => sprintf('%d.%02d', intdiv($part, 100), $part % 100), 'method' => $way, 'bank_account_id' => $d['bank_account_id'] ?? null, 'paid_on' => now('Europe/London')->format('Y-m-d'), 'note' => 'Trade-in, delivery '.$batch->id,
                    'request_key' => substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12)]);
            }
            $draft = null;
            if (!$was) {
                foreach ($put as $to => $list) foreach (PhoneStock::units($shop, [$branch], PhoneStock::serials(implode(' ', $list))) as $u) \App\Services\Phones\PhoneMoves::put($u, $to, (int) $r->user()->id, null, "Delivery $batch->id");
                foreach ($tech as $id => $list) foreach (PhoneStock::units($shop, [$branch], PhoneStock::serials(implode(' ', $list))) as $u) \App\Services\Phones\PhoneMoves::put($u, 'technician', (int) $r->user()->id, (int) $id, "Delivery $batch->id", 'With '.$staff[$id]);
                if (Accounts::more() && $r->boolean('id_next')) \App\Services\RaSellerIds::attach($shop, $d['request_key'], (int) $r->user()->id, (int) $batch->id);
                T::audit($shop, (int) $r->user()->id, 'phones.trade_in', ['batch' => $batch->id, 'id_checked_and_theirs_to_sell' => true, 'taken_off_pence' => $less]);
                if ($d['then'] === 'sale' && !empty($d['sell'])) $draft = \App\Services\Phones\PhoneDrafts::save($shop, $branch, (int) $r->user()->id, null, $customer, ['lines' => $d['sell']]);
            }
            return [$batch, $total, $a->id, $customer, $draft];
        }, 3);
        if (Accounts::more()) \App\Services\RaSellerIds::drop($shop, $d['request_key'], (int) $r->user()->id); // taken, then not wanted after all
        if ($rows && ($ids = PhoneStock::ids($shop, $rows))) $r->session()->flash('print_units', $ids);
        $other = array_sum(array_column($items, 'quantity'));
        $n = $items ? ($rows ? $batch->unit_count.($batch->unit_count === 1 ? ' device and ' : ' devices and ') : '').$other.($other === 1 ? ' accessory' : ' accessories').($rows || $other > 1 ? ' are' : ' is').' in stock.' : $batch->unit_count.($batch->unit_count === 1 ? ' device is' : ' devices are').' in stock.';
        // The ID page first, then on to where this would have gone.
        $go = fn ($to) => $r->boolean('id_next') && in_array($r->user()->ra_role, ['owner', 'manager'], true) && \App\Services\RaSellerIds::on($shop) && !(\App\Services\RaSellerIds::row($shop, (int) $batch->id, \App\Services\RaSellerIds::PHONES)->notice_at ?? null) ? tap(redirect()->route('ra.seller-phones', $batch->id), fn () => $r->session()->put("seller_next.$batch->id", $to->getTargetUrl())) : $to;
        if ($d['then'] === 'sale') return $go(redirect()->route('ra.phones.sale', $draft ? ['draft' => $draft] : ['branch' => $branch, 'customer' => $customer])->with('message', $n.' You owe them '.T::money($total).', and it comes off this sale when you take payment.'));
        return $go($d['then'] === 'account' ? redirect()->route('ra.accounts.show', $pay)->with('message', $n.' '.T::money($total).' is on their account.') : redirect()->route('ra.phones.delivery', $batch->id)->with('message', $n.' '.T::money($ways ? array_sum($ways) : $total).' written down as paid to them.'.($ways && $total > array_sum($ways) ? ' '.T::money($total - array_sum($ways)).' stays on their account.' : '')));
    }

    // ---------------------------------------------------------------- an order to a supplier, from a file

    public function orderExample(Request $r)
    {
        $this->who($r);
        return PhoneSheet::download('order-lines', ['Make', 'Model', 'Capacity', 'Grade', 'Colour', 'Quantity', 'Price'], [['Apple', 'iPhone 13', '128GB', 'A', 'Midnight', '5', 18000]]);
    }

    public function orderSave(Request $r, RaSwitchImport $files, RaPurchaseOrdersController $orders)
    {
        [$shop, $branches] = $this->who($r);
        $branch = $this->at($r, $branches);
        $d = $r->validate(['file' => 'required|file|max:5120', 'supplier_id' => 'nullable|integer', 'new_supplier' => 'nullable|string|max:180']);
        $id = DB::transaction(function () use ($r, $shop, $branch, $d, $files, $orders) {
            $lines = array_map(fn ($l) => ['product_id' => $l['id'], 'quantity' => $l['quantity'], 'unit_cost' => number_format(($l['pence'] ?? 0) / 100, 2, '.', '')], self::fromFile($shop, $files->read($r->file('file')), 50));
            $supplier = PhoneStock::supplier($shop, (int) ($d['supplier_id'] ?? 0) ?: null, $d['new_supplier'] ?? null) ?? T::no('Choose the supplier.', 'supplier_id');
            $in = Request::create('/internal/order', 'POST', ['ra_branch_id' => $branch, 'supplier_id' => $supplier, 'lines' => $lines]);
            $in->setUserResolver(fn () => $r->user());
            $orders->create($in);
            return (int) DB::table('ra_purchase_orders')->where('ra_shop_id', $shop)->where('created_by', $r->user()->id)->max('id');
        }, 3);
        return redirect()->route('ra.po.show', $id)->with('message', 'Draft purchase order made from your file. Check it, then submit it.');
    }

    /** Lines of an order from Excel or CSV. A phone we don't have yet is made as a product. @return list<array{id: int, quantity: int, pence: ?int, tax: ?string}> */
    protected static function fromFile(int $shop, array $in, int $max): array
    {
        $norm = fn ($s) => trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower((string) $s)));
        $at = [];
        foreach (['name' => ['item', 'name', 'product', 'description'], 'sku' => ['sku', 'code'], 'type' => ['type'], 'make' => ['make', 'brand', 'manufacturer'], 'model' => ['model'], 'capacity' => ['capacity', 'storage', 'size'], 'grade' => ['grade', 'condition'], 'colour' => ['colour', 'color'], 'qty' => ['quantity', 'qty'], 'tax' => ['tax', 'vat', 'tax category', 'tax type'], 'price' => ['price', 'unit cost', 'cost', 'purchase price', 'rate']] as $f => $want)
            foreach ($in['headings'] as $i => $h) if (in_array($norm($h), $want, true)) { $at[$f] = $i; break; }
        if (!isset($at['qty']) || !(isset($at['name']) || isset($at['sku']) || (isset($at['make'], $at['model'])))) T::no('The file needs Quantity, and either Item or both Make and Model. Download our example to see the headings.', 'file');
        if (count($in['rows']) > $max) T::no("One order can hold up to $max lines. This file has ".count($in['rows']).'.', 'file');
        $lines = [];
        foreach ($in['rows'] as $n => $row) {
            $v = fn ($f, $max = 180) => isset($at[$f]) ? T::clean((string) ($row[$at[$f]] ?? ''), $max) : '';
            $line = 'Row '.($n + 2).': ';
            if (!preg_match('/^[1-9]\d{0,4}$/D', $v('qty'))) T::no($line.'type a whole number in Quantity. Nothing was ordered.', 'file');
            $all = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1);
            $p = $v('sku') !== '' ? (clone $all)->where('sku', $v('sku'))->value('id') : null;
            if (!$p && $v('name') !== '') $p = (clone $all)->whereRaw('LOWER(name) = ?', [mb_strtolower($v('name'))])->value('id');
            if (!$p && $v('make') !== '' && $v('model') !== '') {
                $x = PhoneStock::check($shop, [['type' => $v('type'), 'make' => $v('make'), 'model' => $v('model'), 'capacity' => $v('capacity'), 'grade' => $v('grade'), 'colour' => $v('colour'), 'imei' => '356938035643809']])['rows'][0];
                $p = PhoneStock::product($shop, ['sale' => 0] + $x);
            }
            if (!$p) T::no($line.'we don\'t know this item. Use its name or SKU from your stock, or give Make and Model. Nothing was ordered.', 'file');
            $lines[] = ['id' => (int) $p, 'quantity' => (int) $v('qty'), 'pence' => T::pence($v('price'), $line.'the price', 'file'), 'tax' => preg_match('/margin|reverse|standard/i', $v('tax'), $m) ? strtolower($m[0]) : null];
        }
        if (!$lines) T::no('This file has no lines.', 'file');
        return $lines;
    }

    public function orderPdf(Request $r, int $id)
    {
        [$shop, $branches] = $this->who($r);
        $o = DB::table('ra_purchase_orders as o')->join('ra_po_suppliers as s', 's.id', '=', 'o.ra_po_supplier_id')->join('ra_branches as b', 'b.id', '=', 'o.ra_branch_id')->where('o.ra_shop_id', $shop)->whereIn('o.ra_branch_id', $this->ids($branches))->where('o.id', $id)->first(['o.*', 's.name as supplier', 'b.name as branch', 'b.address', 'b.phone']) ?? abort(404);
        $p = new PhonePdf($o->reference);
        $x = PhoneNames::on() ? DB::table('ra_phone_order_papers')->where('ra_purchase_order_id', $id)->first() : null;
        $cur = $x?->currency; $in = fn (int $p) => $cur ? intdiv($p * (int) $x->rate_micro + 500000, 1000000) : $p; $say = fn (int $p) => Currency::money($p, $cur);
        $top = \App\Services\Phones\Papers::top($p, $shop); $rule = PhoneRules::shop($shop);
        $p->text(40, 790 - $top, 'Purchase order', 20, true);
        $p->text(555, 794 - $top, (string) DB::table('ra_shops')->where('id', $shop)->value('name'), 12, true, 'r');
        $p->text(555, 778 - $top, $o->reference.($o->status === 'draft' ? ' (draft)' : ''), 10, false, 'r');
        $p->text(555, 764 - $top, $x?->ordered_on ? \Carbon\Carbon::parse($x->ordered_on)->format('d M Y') : \Carbon\Carbon::parse($o->created_at)->setTimezone('Europe/London')->format('d M Y'), 9, false, 'r');
        if ($x?->type) $p->text(555, 750 - $top, 'Type: '.$x->type, 9, false, 'r');
        $p->y = 752 - $top;
        $p->para('To '.$o->supplier, 11, true);
        $p->para($rule['order_to'] !== '' ? "Deliver to\n".$rule['order_to'] : trim('Deliver to '.$o->branch."\n".$o->address."\n".$o->phone), 9, false, 40, 300);
        if (!empty($o->expected_delivery_on)) $p->para('Expected '.\Carbon\Carbon::parse($o->expected_delivery_on)->format('d M Y'), 9);
        if ($x?->delivery_note) $p->para('Delivery: '.$x->delivery_note, 9);
        $p->y -= 10;
        $lines = DB::table('ra_purchase_order_lines')->where('ra_purchase_order_id', $id)->orderBy('id')->get();
        $p->table([['Item', 305], ['Quantity', 60, 'r'], ['Price each', 75, 'r'], ['Total', 75, 'r']], $lines->map(fn ($l) => [$l->product_name, (string) $l->quantity, $l->unit_cost_pence ? $say($in((int) $l->unit_cost_pence)) : '', $l->unit_cost_pence ? $say($in((int) $l->unit_cost_pence) * $l->quantity) : ''])->all());
        $p->y -= 6;
        $p->room(40);
        $goods = (int) $lines->sum(fn ($l) => $in((int) $l->unit_cost_pence) * $l->quantity); $less = min($goods, $in((int) ($x->discount_pence ?? 0))); $net = $goods - $less;
        $vat = ($x->vat ?? 'none') === 'added' ? intdiv($net * 20 + 50, 100) : 0;
        $under = array_filter([$less ? 'Discount -'.$say($less) : '', $vat ? 'VAT at 20% '.$say($vat) : '']);
        if ($under) { $p->room(40 + 15 * count($under)); $p->text(555, $p->y, 'Items '.$say($goods), 10, false, 'r'); $p->y -= 15; foreach ($under as $line) { $p->text(555, $p->y, $line, 10, false, 'r'); $p->y -= 15; } }
        $p->text(555, $p->y, $lines->sum('quantity').' items    Total '.$say($net + $vat), 11, true, 'r');
        if (($x->vat ?? '') === 'included') { $p->y -= 15; $p->text(555, $p->y, 'Includes VAT at 20% of '.$say(intdiv($net + 3, 6)), 9, false, 'r'); }
        $p->y -= 24;
        if ($o->notes) $p->para((string) $o->notes, 9);
        \App\Services\Phones\Papers::end($p, $shop, 'order_terms');
        return response($p->out(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$o->reference.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    // ---------------------------------------------------------------- questions and checks

    public function ask(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $d = $r->validate(['q' => 'nullable|string|max:200', 'show' => 'nullable|in:'.implode(',', array_keys(PhoneAsk::SHOW)), 'by' => 'nullable|in:'.implode(',', array_keys(PhoneAsk::BY)), 'from' => 'nullable|date_format:Y-m-d|after:2010-01-01', 'to' => 'nullable|date_format:Y-m-d|before:2100-01-01', 'top' => 'nullable|integer|min:0|max:200', 'only' => 'nullable|string|max:120', 'format' => 'nullable|in:xlsx,pdf']);
        $q = T::clean($d['q'] ?? '', 200);
        $a = PhoneAsk::read($q);
        $typed = isset($d['show']);
        if ($typed) $a = ['show' => $d['show'], 'by' => $d['by'] ?? $a['by'], 'from' => $d['from'] ?? $a['from'], 'to' => $d['to'] ?? $a['to'], 'top' => (int) ($d['top'] ?? 0), 'only' => T::clean($d['only'] ?? '', 120)];
        if ($a['from'] > $a['to']) [$a['from'], $a['to']] = [$a['to'], $a['from']];
        if (\Carbon\CarbonImmutable::parse($a['from'])->diffInDays($a['to']) > 800) T::no('Choose two years or less.', 'from');
        $facts = PhoneReports::facts($shop, $this->ids($branches), $a['from'], $a['to']);
        if (!$typed && $q !== '') $a['only'] = PhoneAsk::named($q, $facts);
        $rows = PhoneAsk::answer($facts, $a);
        $count = $a['show'] === 'items';
        $say = PhoneAsk::SHOW[$a['show']].' by '.mb_strtolower(PhoneAsk::BY[$a['by']]).($a['only'] !== '' ? ', only '.$a['only'] : '');
        $days = \Carbon\Carbon::parse($a['from'])->format('d M Y').($a['to'] !== $a['from'] ? ' to '.\Carbon\Carbon::parse($a['to'])->format('d M Y') : '');
        $show = fn ($n) => $count ? number_format($n) : T::money($n);
        if (($d['format'] ?? '') === 'xlsx') return PhoneSheet::download('answer', [PhoneAsk::BY[$a['by']], PhoneAsk::SHOW[$a['show']]], array_map(fn ($x) => [$x[0], $count ? (string) $x[1] : $x[1]], $rows));
        if (($d['format'] ?? '') === 'pdf') {
            $p = new PhonePdf($say);
            $p->para($say, 16, true);
            $p->para($days, 10);
            $p->y -= 8;
            $p->table([[PhoneAsk::BY[$a['by']], 400], [PhoneAsk::SHOW[$a['show']], 115, 'r']], array_map(fn ($x) => [$x[0], $show($x[1])], $rows));
            $p->y -= 6;
            $p->room(20);
            $p->text(555, $p->y, 'Total '.$show(array_sum(array_column($rows, 1))), 11, true, 'r');
            return response($p->out(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="answer.pdf"', 'Cache-Control' => 'private, no-store']);
        }
        return view('ra.phones.ask', ['q' => $q, 'a' => $a, 'rows' => $rows, 'say' => $say, 'days' => $days, 'count' => $count, 'show' => $show]);
    }

    public function checks(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $ids = $this->ids($branches);
        return view('ra.phones.checks', ['checks' => PhoneChecks::all($shop, $ids), 'seen' => PhoneChecks::hash(PhoneChecks::counts($shop, $ids))]);
    }

    public function checksFix(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $n = PhoneChecks::fix($shop, $this->ids($branches), (int) $r->user()->id, $r->validate(['seen' => 'required|string|size:64'])['seen']);
        return back()->with('message', $n.($n === 1 ? ' count is' : ' counts are').' now the same as the IMEIs.');
    }

    // ---------------------------------------------------------------- monthly costs, visits, invoices sent

    public function monthly(Request $r)
    {
        [$shop] = $this->who($r);
        $month = MonthlyCosts::month($r->query('month'));
        return view('ra.accounts.monthly', ['month' => $month, 'costs' => MonthlyCosts::list($shop, $month), 'accounts' => Accounts::query($shop)->where('a.active', 1)->whereNotIn('a.kind', ['bank', 'customer'])->orderBy('name')->get()]);
    }

    public function monthlySave(Request $r)
    {
        [$shop] = $this->who($r);
        $d = $r->validate(['id' => 'nullable|integer', 'name' => 'required|string|max:120', 'amount' => 'required|string|max:20', 'day' => 'required|integer|min:1|max:28', 'account_id' => 'nullable|integer']);
        MonthlyCosts::save($shop, (int) $r->user()->id, (int) ($d['id'] ?? 0) ?: null, $d);
        return back()->with('message', 'Saved.');
    }

    public function monthlyPost(Request $r)
    {
        [$shop] = $this->who($r);
        $d = $r->validate(['month' => 'required|date_format:Y-m', 'pick' => 'required|array|min:1|max:200', 'pick.*' => 'integer'], ['pick.required' => 'Tick at least one cost.']);
        $n = MonthlyCosts::post($shop, (int) $r->user()->id, $d['month'], array_map('intval', $d['pick']));
        return back()->with('message', $n ? $n.($n === 1 ? ' cost' : ' costs').' entered. Each one is owed until you pay it.' : 'These were already entered for this month.');
    }

    public function monthlyStop(Request $r, int $id)
    {
        [$shop] = $this->who($r);
        MonthlyCosts::stop($shop, $id);
        return back()->with('message', 'Taken off the list. What was already entered stays.');
    }

    public function visits(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $gap = (int) PhoneRules::shop($shop)['visit_days'];
        $last = DB::table('ra_sales')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $this->ids($branches))->where('status', 'completed')->whereNotNull('ra_customer_id')->groupBy('ra_customer_id')->selectRaw('ra_customer_id, MAX(created_at) as last, COUNT(*) as n, SUM(total_pence) as spent')->get()->keyBy('ra_customer_id');
        $back = DB::table('ra_sale_return_lines as l')->join('ra_sale_returns as t', 't.id', '=', 'l.ra_sale_return_id')->join('ra_sales as s', 's.id', '=', 't.ra_sale_id')->where('s.ra_shop_id', $shop)->whereIn('t.status', ['approved', 'completed'])->whereNotNull('s.ra_customer_id')->groupBy('s.ra_customer_id')->selectRaw('s.ra_customer_id as c, SUM(l.amount_pence) as n')->pluck('n', 'c');
        $bal = Accounts::balances($shop);
        $rows = Accounts::query($shop)->where('a.active', 1)->whereNotNull('a.ra_customer_id')->get()->filter(fn ($a) => $last->has($a->ra_customer_id))->map(function ($a) use ($last, $gap, $bal, $back) {
            $x = $last[$a->ra_customer_id];
            $a->last = \Carbon\CarbonImmutable::parse($x->last, 'UTC')->setTimezone('Europe/London');
            $a->days = (int) $a->last->startOfDay()->diffInDays(now('Europe/London')->startOfDay());
            $a->late = $a->days - ($a->visit_days ?: $gap);
            [$a->sales, $a->spent, $a->balance] = [(int) $x->n, (int) $x->spent - (int) ($back[$a->ra_customer_id] ?? 0), $bal[(int) $a->id] ?? 0];
            return $a;
        });
        $all = $r->query('show') === 'all';
        $rows = ($all ? $rows : $rows->where('late', '>=', 0))->sortByDesc('spent')->values();
        if ($r->query('format') === 'xlsx') return PhoneSheet::download('customers-to-visit', ['Name', 'Phone', 'Email', 'Last bought', 'Days ago', 'Sales', 'Spent', 'They owe'], $rows->map(fn ($a) => [$a->name, $a->phone, $a->email, $a->last->format('d M Y'), (string) $a->days, (string) $a->sales, $a->spent, max(0, $a->balance)]));
        return view('ra.accounts.visits', ['rows' => $rows->take(500), 'more' => max(0, $rows->count() - 500), 'gap' => $gap, 'all' => $all]);
    }

    public function group(Request $r, int $id)
    {
        [$shop, , $s] = $this->finished($r, $id);
        $d = $r->validate(['request_key' => 'required|uuid']);
        return response()->json(Invoices::group($r->user(), $shop, (int) $s->id, $d['request_key']));
    }

    public function sent(Request $r)
    {
        [$shop, $branches] = $this->who($r);
        $whatsapp = $r->query('channel') === 'whatsapp';
        abort_if($whatsapp && !\App\Services\Phones\OldWords::for($r->user()), 404);
        $rows = DB::table('ra_sale_sends as x')
            ->when($whatsapp, fn ($q) => $q->whereIn('x.how', ['whatsapp', 'group'])->where('s.ra_shop_id', $shop))->join('ra_sales as s', 's.id', '=', 'x.ra_sale_id')->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')->leftJoin('users as u', 'u.id', '=', 'x.user_id')->where('x.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $this->ids($branches))
            ->orderByDesc('x.id')->limit(PhoneList::MAX)->get(['x.*', 'c.name as customer', 'u.name as person']);
        $how = fn ($x) => ['email' => ['sent' => 'Emailed', 'failed' => 'Email failed'][$x->status] ?? 'Email started', 'whatsapp' => 'WhatsApp opened', 'group' => 'WhatsApp group opened'][$x->how] ?? $x->how;
        if ($whatsapp) {
            $list = PhoneList::show($r, 'whatsapp-activity', [
                'id' => ['ID'], 'at' => ['Created', 'time'], 'type' => ['Type'], 'to' => ['Phone or group'],
                'related' => ['Related sale'], 'by' => ['By'],
            ], $rows->map(fn ($x) => ['id' => $x->id, 'at' => $x->created_at, 'type' => $how($x),
                'to' => $x->sent_to, 'related' => '#'.$x->ra_sale_id, 'by' => $x->person]),
                ['keep' => ['channel' => 'whatsapp']]);
            return is_array($list) ? view('ra.phones.matched_list', $list + ['title' => 'WhatsApp activity',
                'description' => 'Opening a chat for an invoice does not confirm sending or delivery.']) : $list;
        }
        $list = PhoneList::show($r, 'invoices-sent', ['at' => ['When', 'time'], 'sale' => ['Sale'], 'customer' => ['Customer'], 'how' => ['How'], 'to' => ['To'], 'person' => ['By']],
            $rows->map(fn ($x) => ['at' => $x->created_at, 'sale' => '#'.$x->ra_sale_id, 'customer' => $x->customer ?? 'Walk-in', 'how' => $how($x), 'to' => $x->sent_to, 'person' => $x->person, '_to' => ['sale' => route('ra.sales.show', $x->ra_sale_id)]]), ['empty' => 'Nothing sent yet.']);
        return is_array($list) ? view('ra.accounts.sent', $list) : $list;
    }
}
