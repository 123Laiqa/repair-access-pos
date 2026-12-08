<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Support\RaRetailMoney;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** JSON endpoints for gift cards. The till screen design is pending approval. */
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
