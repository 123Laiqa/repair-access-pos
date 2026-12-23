<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Support\RaRetailMoney;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Gift cards: the till screen (index) and its JSON endpoints. */
class RaGiftCardsController extends Controller
{
    public function __construct(private RaGiftCards $cards) {}

    private function branch(Request $r, $branches): int
    {
        $b = (int) $r->input('branch_id');
        abort_unless($branches->contains($b), 403, 'Branch access denied.');
        return $b;
    }

    private function money(Request $r): array
    {
        RaRetailMoney::penceInput($r, 'amount_pence', 'amount');
        return $r->validate([
            'branch_id' => 'required|integer', 'amount_pence' => 'required|integer|min:1',
            'method' => 'required|in:'.implode(',', RaGiftCards::PAY_METHODS), 'idempotency_key' => 'required|uuid',
        ]);
    }

    /** Till screen: sell, look up, reload and (owner) void cards. Managers and owners also see recent cards. */
    public function index(Request $r)
    {
        [$shop, $branches] = $this->cards->actor($r->user());
        $this->cards->requireOn($shop);
        $role = $r->user()->ra_role;
        $recent = in_array($role, ['owner', 'manager'], true)
            ? DB::table('ra_gift_cards')->where('ra_shop_id', $shop)->when(\Illuminate\Support\Facades\Schema::hasColumn('ra_gift_cards', 'kind'), fn ($q) => $q->where('kind', 'gift'))->orderByDesc('id')->limit(50)
                ->get(['id', 'code_last4', 'balance_pence', 'status', 'expires_on', 'created_at'])
            : collect();
        return view('ra.extras.gift_cards', [
            'branches' => DB::table('ra_branches')->whereIn('id', $branches->all())->orderBy('name')->get(['id', 'name']),
            'customers' => DB::table('ra_customers')->where('ra_shop_id', $shop)->orderBy('name')->limit(500)->get(['id', 'name', 'phone']),
            'recent' => $recent, 'role' => $role, 'methods' => RaGiftCards::PAY_METHODS,
        ]);
    }

    public function issue(Request $r)
    {
        [$shop, $branches] = $this->cards->actor($r->user());
        $data = $this->money($r) + $r->validate(['code' => 'nullable|string|max:40', 'customer_id' => 'nullable|integer',
            'expires_on' => 'nullable|date|after:today']);
        $out = $this->cards->issue($shop, $this->branch($r, $branches), (int) $r->user()->id, $data);
        return response()->json($out, $out['replayed'] ? 200 : 201);
    }

    public function reload(Request $r, int $id)
    {
        [$shop, $branches] = $this->cards->actor($r->user());
        $data = $this->money($r);
        return response()->json($this->cards->reload($shop, $this->branch($r, $branches), (int) $r->user()->id, $id, $data));
    }

    public function lookup(Request $r)
    {
        [$shop] = $this->cards->actor($r->user());
        $this->cards->requireOn($shop);
        $data = $r->validate(['code' => 'required|string|max:40']);
        $card = $this->cards->find($shop, $data['code']);
        abort_unless($card, 404, 'Gift card not found.');
        return response()->json($this->cards->view($card));
    }

    public function show(Request $r, int $id)
    {
        [$shop] = $this->cards->actor($r->user(), ['owner', 'manager']);
        $card = DB::table('ra_gift_cards')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($card, 404);
        return response()->json($this->cards->view($card) + ['entries' => $this->cards->history($shop, $id)]);
    }

    public function void(Request $r, int $id)
    {
        [$shop] = $this->cards->actor($r->user(), ['owner']);
        $data = $r->validate(['reason' => 'required|string|max:255']);
        return response()->json($this->cards->void($shop, (int) $r->user()->id, $id, $data['reason']));
    }
}
