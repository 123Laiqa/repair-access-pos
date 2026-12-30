<?php

namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Services\RaSellerIds as S;
use App\Support\RaShopFeatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The seller's ID and photo on a bought device: owner and managers at the computer, and a phone that can only add. */
class RaSellerIdsController extends Controller
{
    private const PRIVATE = ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex'];

    private function shop(Request $r, array $roles = ['owner', 'manager']): int
    {
        $u = $r->user();
        $shop = (int) ($u->ra_shop_id ?? 0);
        abort_unless($u && S::on($shop), 404);
        abort_unless($u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, $roles, true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists() && RaShopFeatures::allows($shop, 'retail-buyback'), 403);
        return $shop;
    }

    /** A trade-in of phones: same page and same rules, opened from the phones pages. */
    private function phones(Request $r, int $id): object
    {
        $u = $r->user();
        $shop = (int) ($u->ra_shop_id ?? 0);
        abort_unless($u && S::on($shop) && \App\Services\Phones\PhoneTrade::shop($shop), 404);
        abort_unless($u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        $b = DB::table('ra_phone_batches as b')->join('ra_trade_accounts as a', fn ($j) => $j->on('a.ra_po_supplier_id', '=', 'b.ra_po_supplier_id')->where('a.ra_shop_id', $shop)->whereNotNull('a.ra_customer_id'))
            ->where('b.ra_shop_id', $shop)->where('b.id', $id)->first(['b.id', 'b.ra_shop_id', 'b.ra_branch_id', 'b.created_at', 'b.unit_count', 'a.name as seller']);
        abort_unless($b && ($u->ra_role === 'owner' || RaBranch::availableTo($u)->whereKey($b->ra_branch_id)->exists()), 404);
        $b->product = 'Trade-in, '.$b->unit_count.($b->unit_count == 1 ? ' device' : ' devices');
        $b->of = S::PHONES; $b->to = 'ra.seller-phones';
        $b->done = (string) $r->session()->get("seller_next.$id", route('ra.phones.delivery', $id));
        return $b;
    }

    /** A trade-in still being typed. Its form's own key stands in for the number it doesn't have yet. */
    private function unfinished(Request $r, string $key): object
    {
        $u = $r->user();
        $shop = (int) ($u->ra_shop_id ?? 0);
        abort_unless($u && S::on($shop) && \App\Services\Phones\PhoneTrade::shop($shop) && \App\Services\Phones\Accounts::more(), 404);
        abort_unless($u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        abort_if(DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->where('request_key', $key)->exists(), 409, 'This trade-in is confirmed already. Open it from Finished trade-ins.');
        abort_if(DB::table('ra_seller_ids')->where('pending_key', $key)->where(fn ($q) => $q->where('ra_shop_id', '!=', $shop)->orWhere('pending_by', '!=', $u->id))->exists(), 404);
        return (object) ['id' => $key, 'ra_shop_id' => $shop, 'of' => S::PENDING, 'to' => 'ra.seller-new'];
    }

    private function purchase(Request $r, int|string $id): object
    {
        if ($r->routeIs('ra.seller-new.*')) return $this->unfinished($r, (string) $id);
        $id = (int) $id;
        if ($r->routeIs('ra.seller-phones', 'ra.seller-phones.*')) return $this->phones($r, $id);
        $b = DB::table('ra_catalog_buy_intakes as b')->join('ra_products as p', 'p.id', '=', 'b.product_id')->leftJoin('ra_customers as c', 'c.id', '=', 'b.customer_id')
            ->where('b.ra_shop_id', $this->shop($r))->where('b.id', $id)->first(['b.id', 'b.ra_shop_id', 'b.ra_branch_id', 'b.created_at', 'b.imei_serial', 'p.name as product', 'c.name as seller']);
        abort_unless($b, 404);
        abort_unless($r->user()->ra_role === 'owner' || RaBranch::availableTo($r->user())->whereKey($b->ra_branch_id)->exists(), 404);
        $b->of = S::DEVICE; $b->to = 'ra.seller-id'; $b->done = route('ra.catalog.index', ['tab' => 'intakes']);
        return $b;
    }

    public function page(Request $r, int|string $intake)
    {
        $b = $this->purchase($r, $intake);
        $row = S::row((int) $b->ra_shop_id, $intake, $b->of);
        $months = S::months((int) $b->ra_shop_id);
        return response()->view('ra.seller-id.page', ['b' => $b, 'row' => $row, 'months' => $months, 'notice' => S::notice((string) DB::table('ra_shops')->where('id', $b->ra_shop_id)->value('name'), $months),
            'openings' => $row ? S::openings($row) : collect(), 'owner' => $r->user()->ra_role === 'owner'])->withHeaders(self::PRIVATE);
    }

    public function state(Request $r, int|string $intake): JsonResponse
    {
        $b = $this->purchase($r, $intake);
        $row = S::row((int) $b->ra_shop_id, $intake, $b->of);
        return response()->json(['told' => (bool) ($row->notice_at ?? null), 'id' => $row->id_at ?? null, 'back' => $row->back_at ?? null, 'person' => $row->person_at ?? null, 'opened' => (bool) ($row->link_seen_at ?? null),
            'expired' => !$row || !$row->link_until || now()->gte($row->link_until)])->withHeaders(self::PRIVATE);
    }

    private function saveTold(Request $r, object $row, ?int $actor): JsonResponse
    {
        $d = $r->validate(['ok' => 'nullable|boolean', 'signature' => 'nullable|string|max:560000']);
        if (empty($d['signature']) && !$r->boolean('ok')) throw ValidationException::withMessages(['ok' => 'Tick the box or let the seller sign.']);
        return $this->attempt(fn () => S::told($row, $d['signature'] ?? null, $actor), 'ok');
    }

    private function savePicture(Request $r, object $row, string $kind, ?int $actor): JsonResponse
    {
        $r->validate(['picture' => 'required|file|max:'.(int) config('ra_seller_id.max_kb').'|mimetypes:image/jpeg,image/png,image/webp'], ['picture.*' => 'That picture could not be used. Take it again.']);
        return $this->attempt(fn () => S::put($row, $kind, $r->file('picture'), $actor), 'picture');
    }

    private function attempt(callable $do, string $field): JsonResponse
    {
        try { $do(); } catch (\InvalidArgumentException $e) { throw ValidationException::withMessages([$field => $e->getMessage()]); }
        return response()->json(['ok' => true])->withHeaders(self::PRIVATE);
    }

    public function told(Request $r, int|string $intake): JsonResponse
    {
        $b = $this->purchase($r, $intake);
        return $this->saveTold($r, S::for((int) $b->ra_shop_id, $intake, $b->of, (int) $r->user()->id), (int) $r->user()->id);
    }

    public function put(Request $r, int|string $intake, string $kind): JsonResponse
    {
        $b = $this->purchase($r, $intake);
        return $this->savePicture($r, S::for((int) $b->ra_shop_id, $intake, $b->of, (int) $r->user()->id), $kind, (int) $r->user()->id);
    }

    public function link(Request $r, int|string $intake): JsonResponse
    {
        $b = $this->purchase($r, $intake);
        return response()->json(['url' => route('ra.seller-phone', S::link(S::for((int) $b->ra_shop_id, $intake, $b->of, (int) $r->user()->id), (int) $r->user()->id))])->withHeaders(self::PRIVATE);
    }

    public function open(Request $r, int|string $intake, string $kind)
    {
        $b = $this->purchase($r, $intake);
        $row = S::row((int) $b->ra_shop_id, $intake, $b->of);
        $bytes = $row ? S::open($row, $kind, (int) $r->user()->id) : null;
        abort_unless($bytes !== null, 404);
        return response($bytes)->withHeaders(self::PRIVATE + ['Content-Type' => $kind === 'signature' ? 'image/png' : 'image/jpeg', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    public function delete(Request $r, int|string $intake)
    {
        $b = $this->purchase($r, $intake);
        $row = S::row((int) $b->ra_shop_id, $intake, $b->of);
        abort_unless($row && $row->notice_at, 404);
        S::wipe($row, 'Deleted by '.$r->user()->ra_role, (int) $r->user()->id);
        return redirect()->route($b->to, $intake)->with('message', 'The ID, photo and signature are deleted.');
    }

    public function settings(Request $r)
    {
        $shop = $this->shop($r, ['owner']);
        return view('ra.seller-id.settings', ['months' => S::months($shop), 'periods' => config('ra_seller_id.periods'), 'ask' => session('seller_ask')]);
    }

    public function saveSettings(Request $r)
    {
        $shop = $this->shop($r, ['owner']);
        $d = $r->validate(['months' => ['required', 'integer', \Illuminate\Validation\Rule::in(array_keys(config('ra_seller_id.periods')))], 'sure' => 'nullable|boolean']);
        $months = (int) $d['months'];
        $gone = $months < S::months($shop) ? S::overdue($shop, $months) : 0;
        if ($gone && !$r->boolean('sure')) return redirect()->route('ra.seller-id.settings')->with('seller_ask', ['months' => $months, 'gone' => $gone]);
        S::setMonths($shop, $months, (int) $r->user()->id);
        return redirect()->route('ra.seller-id.settings')->with('message', 'Saved. Seller ID and photos are kept for '.S::period($months).'.');
    }

    /* ---- The phone ---- */

    private function linked(string $secret): object
    {
        $row = S::byLink($secret);
        abort_unless($row, 410, 'This link has run out. Get a new square on the computer.');
        return $row;
    }

    public function phone(string $secret)
    {
        $row = S::byLink($secret);
        if ($row && !$row->link_seen_at) DB::table('ra_seller_ids')->where('id', $row->id)->update(['link_seen_at' => now()]);
        return response()->view('ra.seller-id.phone', ['row' => $row, 'secret' => $secret,
            'notice' => $row ? S::notice((string) DB::table('ra_shops')->where('id', $row->ra_shop_id)->value('name'), S::months((int) $row->ra_shop_id)) : ''], $row ? 200 : 410)->withHeaders(self::PRIVATE);
    }

    public function phoneTold(Request $r, string $secret): JsonResponse
    {
        $row = $this->linked($secret);
        return $this->saveTold($r, $row, $row->link_by ? (int) $row->link_by : null);
    }

    public function phonePut(Request $r, string $secret, string $kind): JsonResponse
    {
        $row = $this->linked($secret);
        return $this->savePicture($r, $row, $kind, $row->link_by ? (int) $row->link_by : null);
    }
}
