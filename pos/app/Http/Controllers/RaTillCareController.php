<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Services\RaStaffHours;
use App\Services\RaWarrantyCoverage;
use App\Services\Till\RaTillCare as T;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RaTillCareController extends Controller
{
    private const ALL = ['owner', 'manager', 'cashier', 'technician', 'staff'];

    public function __construct(private RaGiftCards $access, private RaStaffHours $people) {}

    /** @return array{int, array<int, string>} */
    private function actor(Request $r, array $roles = ['owner', 'manager']): array
    {
        [$shop, $ids] = $this->access->actor($r->user(), $roles);
        abort_unless(T::enabled($shop), 403, 'Till care is switched off for this shop.');
        return [$shop, DB::table('ra_branches')->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all()];
    }

    // ---- Settings -------------------------------------------------------------------------------

    public function settings(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        return view('ra.till-care.settings', ['s' => T::settings($shop), 'branches' => $branches, 'owner' => $r->user()->ra_role === 'owner',
            'tills' => DB::table('ra_till_names')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->where('active', true)->orderBy('ra_branch_id')->orderBy('name')->get(),
            'rules' => DB::table('ra_till_suggestions as g')->leftJoin('ra_products as w', 'w.id', '=', 'g.when_product_id')->join('ra_products as p', 'p.id', '=', 'g.offer_product_id')->where('g.ra_shop_id', $shop)->where('g.active', true)
                ->orderBy('g.id')->get(['g.*', 'w.name as when_name', 'p.name as offer_name', 'p.price_pence']),
            'categories' => DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', true)->whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->limit(300)->pluck('category')]);
    }

    /** Shop-wide choices are the owner's. */
    public function save(Request $r)
    {
        [$shop] = $this->actor($r, ['owner']);
        $d = $r->validate(['lock_minutes' => ['required', 'integer', Rule::in(array_keys(T::LOCKS))], 'restock' => ['nullable', 'regex:/^\d{1,2}(\.\d{1,2})?$/'], 'suggest' => 'nullable|boolean'],
            ['restock.regex' => 'Enter the fee as a percentage below 100, such as 10 or 12.5.']);
        $row = ['lock_minutes' => (int) $d['lock_minutes'], 'restock_bps' => (int) round((float) ($d['restock'] ?? 0) * 100), 'suggest' => $r->boolean('suggest')];
        DB::table('ra_till_care')->updateOrInsert(['ra_shop_id' => $shop], $row + ['updated_at' => now(), 'created_at' => now()]);
        T::log($shop, (int) $r->user()->id, 'till_care.saved', $row);
        return back()->with('message', 'Saved.');
    }

    public function addTill(Request $r)
    {
        [$shop, $branches] = $this->actor($r);
        $d = $r->validate(['branch' => ['required', Rule::in(array_keys($branches))], 'name' => 'required|string|max:60']);
        $name = trim($d['name']);
        $same = DB::table('ra_till_names')->where('ra_branch_id', $d['branch'])->where('name', $name)->first();
        if ($same?->active) throw ValidationException::withMessages(['name' => 'This branch already has a till with that name.']);
        if ($same) DB::table('ra_till_names')->where('id', $same->id)->update(['active' => true, 'updated_at' => now()]);
        else DB::table('ra_till_names')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => (int) $d['branch'], 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->to(route('ra.till-care').'#tills')->with('message', $name.' added.');
    }

    public function removeTill(Request $r, int $till)
    {
        [$shop, $branches] = $this->actor($r);
        abort_unless(DB::table('ra_till_names')->where('id', $till)->where('ra_shop_id', $shop)->whereIn('ra_branch_id', array_keys($branches))->update(['active' => false, 'updated_at' => now()]), 404);
        return redirect()->to(route('ra.till-care').'#tills')->with('message', 'Till removed. Its past reports are kept.');
    }

    // ---- Suggestions ----------------------------------------------------------------------------

    private function product(int $shop, ?string $code, string $field, bool $offer = false): int
    {
        $rows = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', true)->when($offer, fn ($q) => $q->where('serialized', false))
            ->where(fn ($q) => $q->where('sku', trim((string) $code))->orWhere('barcode', trim((string) $code))->orWhere('name', trim((string) $code)))->limit(2)->pluck('id');
        if (trim((string) $code) === '' || $rows->isEmpty()) throw ValidationException::withMessages([$field => $offer ? 'No product found. Phones and other tracked devices cannot be suggested.' : 'No product found with that name, SKU or barcode.']);
        if ($rows->count() > 1) throw ValidationException::withMessages([$field => 'More than one product matches. Use its SKU.']);
        return (int) $rows[0];
    }

    public function addRule(Request $r)
    {
        [$shop] = $this->actor($r);
        $d = $r->validate(['when_kind' => ['required', Rule::in(['product', 'category', 'repair'])], 'when_product' => 'nullable|string|max:180', 'when_category' => 'nullable|required_if:when_kind,category|string|max:160', 'offer' => 'required|string|max:180', 'message' => 'nullable|string|max:160'],
            ['when_category.required_if' => 'Choose a category.', 'offer.required' => 'Enter the product to suggest.']);
        $row = ['when_kind' => $d['when_kind'], 'when_product_id' => $d['when_kind'] === 'product' ? $this->product($shop, $d['when_product'] ?? '', 'when_product') : null, 'when_category' => $d['when_kind'] === 'category' ? trim($d['when_category']) : null,
            'offer_product_id' => $this->product($shop, $d['offer'], 'offer', true), 'message' => trim($d['message'] ?? '') ?: null];
        if ($row['when_product_id'] === $row['offer_product_id']) throw ValidationException::withMessages(['offer' => 'Choose a different product to suggest.']);
        $id = DB::table('ra_till_suggestions')->insertGetId($row + ['ra_shop_id' => $shop, 'created_at' => now(), 'updated_at' => now()]);
        T::log($shop, (int) $r->user()->id, 'till_suggestion.added', ['id' => $id] + $row);
        return redirect()->to(route('ra.till-care').'#suggestions')->with('message', 'Suggestion added.');
    }

    public function removeRule(Request $r, int $rule)
    {
        [$shop] = $this->actor($r);
        abort_unless(DB::table('ra_till_suggestions')->where('id', $rule)->where('ra_shop_id', $shop)->update(['active' => false, 'updated_at' => now()]), 404);
        T::log($shop, (int) $r->user()->id, 'till_suggestion.removed', ['id' => $rule]);
        return redirect()->to(route('ra.till-care').'#suggestions')->with('message', 'Suggestion removed.');
    }

    public function suggest(Request $r)
    {
        [$shop, $branches] = $this->actor($r, ['owner', 'manager', 'cashier']);
        $d = $r->validate(['branch' => ['required', Rule::in(array_keys($branches))], 'ids' => 'required|array|max:100', 'ids.*' => 'integer']);
        $g = T::suggest($shop, (int) $d['branch'], array_map('intval', $d['ids']));
        return response()->json(['suggestion' => $g ? ['id' => (int) $g->id, 'name' => $g->name, 'sku' => $g->sku, 'price_pence' => (int) $g->price_pence, 'message' => $g->message] : null])->header('Cache-Control', 'no-store');
    }

    // ---- Warranty from the till -----------------------------------------------------------------

    public function warranty(Request $r)
    {
        [$shop, $branches] = $this->actor($r, ['owner', 'manager', 'cashier', 'technician']);
        $q = trim($r->validate(['q' => 'nullable|string|max:100'])['q'] ?? '');
        $rows = collect();
        if (mb_strlen($q) >= 2) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
            $ticket = preg_match('/^(?:#?RA-R|#)?0*(\d{1,9})$/i', $q, $m) ? (int) $m[1] : 0;
            $rows = DB::table('ra_repairs as r')->leftJoin('ra_customers as c', 'c.id', '=', 'r.ra_customer_id')->where('r.ra_shop_id', $shop)->whereIn('r.ra_branch_id', array_keys($branches))->whereIn('r.status', ['completed', 'collected'])
                ->where(fn ($w) => $w->where('r.id', $ticket)->orWhereRaw("r.imei_serial LIKE ? ESCAPE '!'", [$like])->orWhereRaw("c.name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("c.phone LIKE ? ESCAPE '!'", [$like])->orWhereRaw("r.device_model LIKE ? ESCAPE '!'", [$like]))
                ->orderByDesc('r.id')->limit(30)->get(['r.*', 'c.name as customer']);
            $cover = app(RaWarrantyCoverage::class);
            foreach ($rows as $x) $x->cover = (object) $cover->forRepair($x);
        }
        return view('ra.till-care.warranty', ['q' => $q, 'rows' => $rows, 'branches' => $branches, 'canClaim' => $r->user()->ra_role !== 'cashier']);
    }

    // ---- Restocking fee -------------------------------------------------------------------------

    /** Kept back from one approved return, before any refund is requested. */
    public function fee(Request $r, int $return)
    {
        [$shop, $branches] = $this->actor($r);
        $d = $r->validate(['fee' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'], 'reason' => 'required|string|min:3|max:200', 'agreed' => 'accepted'],
            ['fee.regex' => 'Enter the fee as an amount, such as 5.00.', 'agreed.accepted' => 'Tick to confirm the item is not faulty and the customer agreed to this fee.']);
        $fee = (int) round((float) $d['fee'] * 100);
        DB::transaction(function () use ($r, $shop, $branches, $return, $fee, $d) {
            // Same order of locks as a refund request: the sale, then the return.
            $seen = DB::table('ra_sale_returns')->where('id', $return)->where('ra_shop_id', $shop)->first();
            abort_unless($seen && isset($branches[(int) $seen->ra_branch_id]), 404);
            DB::table('ra_sales')->where('id', $seen->ra_sale_id)->where('ra_shop_id', $shop)->lockForUpdate()->first();
            $row = DB::table('ra_sale_returns')->where('id', $return)->lockForUpdate()->first();
            $stop = fn (string $m) => throw ValidationException::withMessages(['fee' => $m]);
            if ($row->status !== 'approved') $stop('Approve the return first.');
            if (DB::table('ra_sale_refunds')->where('ra_sale_return_id', $return)->whereIn('status', ['pending', 'completed'])->exists()) $stop('A refund was already requested for this return, so the fee cannot change.');
            if (DB::table('ra_retail_account_credits')->where('ra_sale_return_id', $return)->exists()) $stop('This sale was split or part paid. A restocking fee cannot be used on it.');
            $total = (int) DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $return)->sum('amount_pence');
            if ($fee >= $total) $stop('The fee must be less than the £'.number_format($total / 100, 2).' being returned.');
            $old = (int) DB::table('ra_restocking_fees')->where('ra_sale_return_id', $return)->value('fee_pence');
            if ($fee === 0) DB::table('ra_restocking_fees')->where('ra_sale_return_id', $return)->delete();
            else DB::table('ra_restocking_fees')->updateOrInsert(['ra_sale_return_id' => $return], ['ra_shop_id' => $shop, 'ra_branch_id' => $row->ra_branch_id, 'fee_pence' => $fee, 'reason' => $d['reason'], 'user_id' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            T::log($shop, (int) $r->user()->id, 'restocking_fee.set', ['return_id' => $return, 'from_pence' => $old, 'to_pence' => $fee, 'reason' => $d['reason']]);
        }, 3);
        return back()->with('message', $fee ? 'Restocking fee of £'.number_format($fee / 100, 2).' saved. The refund is reduced by that amount.' : 'Restocking fee removed.');
    }

    // ---- Screen lock ----------------------------------------------------------------------------

    public function lock(Request $r)
    {
        abort_unless(T::canLock($r->user()), 403);
        if (!$r->session()->has(T::LOCKED)) {
            $r->session()->put(T::LOCKED, (int) $r->user()->id);
            T::log((int) $r->user()->ra_shop_id, (int) $r->user()->id, 'screen.locked', ['by' => $r->boolean('auto') ? 'timer' : 'person']);
        }
        return $r->expectsJson() ? response()->json(['locked' => true]) : redirect()->route('ra.lock');
    }

    public function locked(Request $r)
    {
        if (!T::canLock($r->user()) || !$r->session()->has(T::LOCKED)) return redirect()->route('ra.home');
        return response()->view('ra.till-care.lock', ['name' => $r->user()->name, 'hasPin' => $this->people->hasPin($r->user()), 'others' => $this->others($r)])->header('Cache-Control', 'no-store');
    }

    /** People this till can be handed to with only a PIN: never an owner or manager, and never someone with two-step sign-in. */
    private function others(Request $r)
    {
        $ids = $this->people->pinPeople($r->user())->pluck('id');
        return \App\Models\User::whereIn('id', $ids)->whereIn('ra_role', T::PIN_ROLES)->whereNull('ra_support_grant_id')->orderBy('name')->get()->reject(fn ($u) => $u->hasMfa() || $u->mfaRequired())->values();
    }

    public function open(Request $r)
    {
        $u = $r->user();
        abort_unless(T::canLock($u), 403);
        $d = $r->validate(['secret' => 'required|string|max:200']);
        $key = 'ra-screen-lock:'.$u->id;
        if (RateLimiter::tooManyAttempts($key, 5)) throw ValidationException::withMessages(['secret' => 'Too many wrong tries. Wait 15 minutes, or sign out.']);
        RateLimiter::hit($key, 900);
        $pin = DB::table('ra_till_pins')->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->first();
        $ok = ($pin && preg_match('/^[0-9]{6}$/D', $d['secret']) && hash_equals((string) $pin->verifier, hash_pbkdf2('sha256', $d['secret'], hex2bin($pin->salt), (int) $pin->iterations, 64))) || Hash::check($d['secret'], (string) $u->password);
        if (!$ok) throw ValidationException::withMessages(['secret' => 'That is not right. Try again.']);
        RateLimiter::clear($key);
        $r->session()->forget(T::LOCKED);
        return $r->expectsJson() ? response()->json(['locked' => false]) : redirect()->route('ra.home');
    }

    /** Hand the till to someone else. Their own PIN proves who they are; the session starts again as them. */
    public function switch(Request $r)
    {
        $from = $r->user();
        abort_unless(T::canLock($from), 403);
        $d = $r->validate(['user_id' => 'required|integer', 'pin' => 'required|string|max:6']);
        if (!$this->others($r)->firstWhere('id', (int) $d['user_id'])) throw ValidationException::withMessages(['user_id' => 'Choose a person from the list.']);
        $to = $this->people->byPin($from, (int) $d['user_id'], $d['pin']);
        T::log((int) $from->ra_shop_id, (int) $to->id, 'screen.person_changed', ['from_user_id' => $from->id, 'to_user_id' => $to->id]);
        // The last person must not come back through "keep me signed in" on this till.
        app(\App\Services\RaSignInMemory::class)->forgetThisDevice($r, $from);
        Auth::logout();
        $r->session()->invalidate();
        Auth::login($to);
        $r->session()->regenerate();
        $r->session()->regenerateToken();
        return $r->expectsJson() ? response()->json(['go' => route('ra.home')]) : redirect()->route('ra.home');
    }

    public function pin(Request $r)
    {
        [$shop] = $this->actor($r, self::ALL);
        return view('ra.till-care.pin', ['hasPin' => $this->people->hasPin($r->user())]);
    }

    public function savePin(Request $r)
    {
        $this->actor($r, self::ALL);
        $d = $r->validate(['pin' => 'required|string|size:6|confirmed', 'password' => 'required|string|max:200']);
        $this->people->setPin($r->user(), $d['pin'], $d['password']);
        return back()->with('message', 'PIN saved.');
    }
}
