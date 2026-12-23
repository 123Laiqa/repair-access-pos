<?php

namespace App\Http\Controllers;

use App\Services\RaCustomerRecords;
use App\Services\RaEstimates as S;
use App\Services\RaGiftCards;
use App\Services\RaStaffHours as H;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Estimates: list, builder, printed copy, customer's answer and booking in. */
class RaEstimatesController extends Controller
{
    public const PERSON = ['branch_id' => 'required|integer', 'customer_id' => 'nullable|integer', 'name' => 'required|string|max:160', 'phone' => 'nullable|string|max:40', 'email' => 'nullable|email:rfc|max:254',
        'device_brand' => 'nullable|string|max:100', 'device_model' => 'nullable|string|max:130'];

    public function __construct(private RaGiftCards $access) {}

    /** @return array{int, array<int, string>} */
    public static function actor(Request $r, RaGiftCards $access): array
    {
        [$shop, $ids] = $access->actor($r->user());
        abort_unless(S::enabled($shop), 403, 'Estimates are switched off for this shop.');
        return [$shop, DB::table('ra_branches')->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all()];
    }

    /** Contact and device columns for a lead or an estimate, checked against this shop. */
    public static function person(array $d, int $shop, array $branches): array
    {
        abort_unless(isset($branches[(int) $d['branch_id']]), 403);
        $c = (int) ($d['customer_id'] ?? 0) ?: null;
        if ($c && !DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $c)->exists()) throw ValidationException::withMessages(['name' => 'Choose the customer again.']);
        return ['ra_branch_id' => (int) $d['branch_id'], 'ra_customer_id' => $c] + array_map(fn ($v) => ($v = trim((string) $v)) === '' ? null : $v, array_intersect_key($d + ['phone' => null, 'email' => null, 'device_brand' => null, 'device_model' => null], array_flip(['name', 'phone', 'email', 'device_brand', 'device_model'])));
    }

    private function find(int $shop, array $branches, int $id): object
    {
        $e = DB::table('ra_estimates')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->where('id', $id)->first();
        abort_unless($e, 404);
        return $e;
    }

    public function index(Request $r)
    {
        [$shop, $branches] = self::actor($r, $this->access);
        $f = $r->validate(['q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in([...array_keys(S::STATUSES), 'expired'])], 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'branch' => 'nullable|integer']);
        $today = S::today();
        $old = fn ($q, bool $yes) => $yes ? $q->whereIn('status', ['draft', 'sent'])->whereDate('valid_until', '<', $today) : $q->where(fn ($w) => $w->whereNotIn('status', ['draft', 'sent'])->orWhereNull('valid_until')->orWhereDate('valid_until', '>=', $today));
        $base = DB::table('ra_estimates')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->when($f['branch'] ?? null, fn ($q, $b) => $q->where('ra_branch_id', $b))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', H::range($d, $d)[0]))->when($f['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<', H::range($d, $d)[1]))
            ->when(trim($f['q'] ?? ''), function ($q, $s) {
                $like = '%'.strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $q->where(function ($w) use ($s, $like) {
                    foreach (['name', 'phone', 'email', 'device_model', 'imei'] as $c) $w->orWhereRaw("$c LIKE ? ESCAPE '!'", [$like]);
                    if (preg_match('/^(?:E-?)?0*(\d{1,12})$/i', $s, $m)) $w->orWhere('id', $m[1]);
                });
            });
        $counts = $old(clone $base, false)->groupBy('status')->selectRaw('status, COUNT(*) as n, SUM(total_pence) as v')->get()->keyBy('status')->all();
        $counts['expired'] = $old(clone $base, true)->selectRaw('COUNT(*) as n, SUM(total_pence) as v')->first();
        $s = $f['status'] ?? null;
        $rows = (clone $base)->when($s, fn ($q) => $s === 'expired' ? $old($q, true) : $old($q->where('status', $s), false))->orderByDesc('id')->paginate(25)->withQueryString();
        return view('ra.estimates.index', compact('rows', 'counts', 'branches', 'f'));
    }

    public function form(Request $r, ?int $id = null)
    {
        [$shop, $branches] = self::actor($r, $this->access);
        $e = $id ? $this->find($shop, $branches, $id) : null;
        if ($e?->ra_repair_id) return redirect()->route('ra.estimates.show', $id)->with('message', 'This estimate is already booked in, so it cannot be changed.');
        $lead = !$e && $r->query('lead') ? DB::table('ra_leads')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->where('id', (int) $r->query('lead'))->first() : null;
        // The last terms this shop used save typing them again.
        return view('ra.estimates.form', ['e' => $e, 'lead' => $lead, 'branches' => $branches, 'lines' => $e ? DB::table('ra_estimate_lines')->where('ra_estimate_id', $id)->orderBy('id')->get() : collect(),
            'terms' => $e ? $e->terms : DB::table('ra_estimates')->where('ra_shop_id', $shop)->orderByDesc('id')->value('terms')]);
    }

    public function products(Request $r)
    {
        [$shop] = self::actor($r, $this->access);
        $like = '%'.strtr(trim($r->validate(['q' => 'required|string|min:2|max:80'])['q']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        return response()->json(DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("sku LIKE ? ESCAPE '!'", [$like]))
            ->orderBy('name')->limit(12)->get(['id', 'name', 'price_pence', 'vat_bps']))->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $r, ?int $id = null)
    {
        [$shop, $branches] = self::actor($r, $this->access);
        if ($id) $this->find($shop, $branches, $id);
        $money = 'regex:/^\d{1,7}(\.\d{1,2})?$/';
        // Empty rows at the bottom of the form are ignored.
        $r->merge(['lines' => array_values(array_filter((array) $r->input('lines', []), fn ($l) => is_array($l) && trim(($l['name'] ?? '').($l['price'] ?? '')) !== ''))]);
        $d = $r->validate(self::PERSON + ['imei' => 'nullable|string|max:120', 'lead_id' => 'nullable|integer', 'valid_until' => 'nullable|date_format:Y-m-d|after_or_equal:'.S::today(), 'discount' => ['nullable', $money], 'notes' => 'nullable|string|max:2500', 'terms' => 'nullable|string|max:3000',
            'lines' => 'required|array|min:1|max:40', 'lines.*.name' => 'required|string|max:180', 'lines.*.quantity' => 'required|integer|min:1|max:999', 'lines.*.price' => ['required', $money], 'lines.*.vat' => 'required|integer|in:0,500,2000', 'lines.*.product' => 'nullable|integer'],
            ['lines.required' => 'Add at least one line.', 'lines.*.price.*' => 'Enter a price such as 49.99.', 'lines.*.name.required' => 'Give each line a name.', 'discount.regex' => 'Enter the discount as an amount, such as 5.00.', 'valid_until.after_or_equal' => 'Choose today or a later date.'], ['lines.*.quantity' => 'quantity']);
        $own = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', array_filter(array_column($d['lines'], 'product')))->pluck('id')->flip();
        $lines = array_map(fn ($l) => ['ra_product_id' => $own->has($l['product'] ?? 0) ? (int) $l['product'] : null, 'name' => trim($l['name']), 'quantity' => (int) $l['quantity'], 'unit_pence' => S::pence($l['price']), 'vat_bps' => (int) $l['vat']], $d['lines']);
        $lead = !empty($d['lead_id']) && DB::table('ra_leads')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->where('id', $d['lead_id'])->exists() ? ['ra_lead_id' => (int) $d['lead_id']] : [];
        $id = S::save($shop, (int) $r->user()->id, $id, self::person($d, $shop, $branches) + $lead + ['imei' => $d['imei'] ?? null, 'valid_until' => $d['valid_until'] ?? null, 'notes' => $d['notes'] ?? null, 'terms' => $d['terms'] ?? null], $lines, S::pence($d['discount'] ?? '0'));
        return redirect()->route('ra.estimates.show', $id)->with('message', 'Estimate saved.');
    }

    public function show(Request $r, int $id)
    {
        [$shop, $branches] = self::actor($r, $this->access);
        $e = $this->find($shop, $branches, $id);
        $vat = fn (string $t, array $w) => \Illuminate\Support\Facades\Schema::hasTable($t) ? trim((string) DB::table($t)->where('ra_shop_id', $shop)->where($w)->value('vat_number')) : '';
        return response()->view('ra.estimates.show', ['e' => $e, 'lines' => DB::table('ra_estimate_lines')->where('ra_estimate_id', $id)->orderBy('id')->get(), 'shop' => DB::table('ra_shops')->find($shop), 'branch' => DB::table('ra_branches')->find($e->ra_branch_id),
            'vatNumber' => $vat('ra_branch_tax_settings', ['ra_branch_id' => $e->ra_branch_id]) ?: $vat('ra_tax_settings', []), 'by' => DB::table('users')->where('id', $e->created_by)->value('name')])->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $r, int $id)
    {
        [$shop, $branches] = self::actor($r, $this->access);
        $e = $this->find($shop, $branches, $id);
        $s = $r->validate(['status' => ['required', Rule::in(['sent', 'accepted', 'declined'])]])['status'];
        if (!DB::table('ra_estimates')->where('id', $id)->whereNull('ra_repair_id')->update(['status' => $s, 'sent_at' => $e->sent_at ?? now(), 'decided_at' => $s === 'sent' ? null : now(), 'updated_at' => now()])) throw ValidationException::withMessages(['status' => 'This estimate is already booked in.']);
        S::log($shop, (int) $r->user()->id, 'estimate.status', ['estimate_id' => $id, 'from' => $e->status, 'to' => $s]);
        return back()->with('message', 'Marked as '.lcfirst(S::STATUSES[$s]).'.');
    }

    public function book(Request $r, int $id)
    {
        [$shop, $branches] = self::actor($r, $this->access);
        $e = $this->find($shop, $branches, $id);
        $customer = (int) $e->ra_customer_id;
        if ($e->ra_repair_id) return redirect()->route('ra.repairs.show', $e->ra_repair_id);
        if ($customer && !DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->exists()) $customer = 0;
        $ticket = DB::transaction(function () use ($r, $e, $shop, $id, $customer) {
            try {
                $customer = $customer ?: (int) app(RaCustomerRecords::class)->createForBooking($r, (int) $e->ra_branch_id, ['name' => $e->name, 'phone' => $e->phone, 'email' => $e->email])['customer_id'];
            } catch (ValidationException) {
                throw ValidationException::withMessages(['name' => 'A customer with this phone or email is already saved. Choose Edit, pick them from the list under Customer, then book it in.']);
            }
            return S::book($shop, (int) $r->user()->id, $id, $customer);
        });
        return redirect()->route('ra.repairs.show', $ticket)->with('message', 'Repair booked from the estimate.');
    }
}
