<?php

namespace App\Http\Controllers;

use App\Services\RaDisplaySignatures;
use App\Services\RaGiftCards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Staff side of customer display signatures (screens and JSON), plus the display's own token API. */
class RaDisplaySignaturesController extends Controller
{
    public function __construct(private RaDisplaySignatures $sig, private RaGiftCards $access) {}

    // ---- Staff (signed in) ----

    public function displays(Request $r)
    {
        [$shop, $branches] = $this->access->actor($r->user(), ['owner', 'manager']);
        if (!$r->expectsJson()) {
            $this->sig->requireOn($shop);
            return view('ra.extras.customer_displays', [
                'branches' => DB::table('ra_branches')->whereIn('id', $branches->all())->orderBy('name')->get(['id', 'name']),
                'displays' => DB::table('ra_customer_displays')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereNull('revoked_at')
                    ->orderBy('name')->get(['id', 'ra_branch_id', 'name', 'paired_at', 'last_seen_at']),
            ]);
        }
        return response()->json(DB::table('ra_customer_displays')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereNull('revoked_at')
            ->orderBy('name')->get(['id', 'ra_branch_id', 'name', 'paired_at', 'last_seen_at']));
    }

    public function pair(Request $r)
    {
        [$shop, $branches] = $this->access->actor($r->user(), ['owner', 'manager']);
        $d = $r->validate(['branch_id' => 'required|integer', 'name' => 'required|string|max:80']);
        abort_unless($branches->contains((int) $d['branch_id']), 403, 'Branch access denied.');
        return response()->json($this->sig->startPairing($shop, (int) $d['branch_id'], (int) $r->user()->id, $d['name']), 201);
    }

    public function revoke(Request $r, int $id)
    {
        [$shop, $branches] = $this->access->actor($r->user(), ['owner', 'manager']);
        $this->sig->revoke($shop, $branches->all(), $id);
        return response()->json(['display_id' => $id, 'revoked' => true]);
    }

    /** Send a repair's latest quote to a paired display at the repair's branch. */
    public function send(Request $r)
    {
        [$shop, $branches] = $this->access->actor($r->user());
        $this->sig->requireOn($shop);
        $repair = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', (int) $r->query('repair'))->whereIn('ra_branch_id', $branches)->first();
        abort_unless($repair, 404);
        $quote = DB::table('ra_repair_quote_versions')->where('ra_shop_id', $shop)->where('ra_repair_id', $repair->id)->orderByDesc('version')->first();
        $displays = DB::table('ra_customer_displays')->where('ra_shop_id', $shop)->where('ra_branch_id', $repair->ra_branch_id)->whereNull('revoked_at')
            ->whereNotNull('paired_at')->orderBy('name')->get(['id', 'name', 'last_seen_at']);
        $recent = DB::table('ra_signature_requests')->where('ra_shop_id', $shop)->where('ra_repair_id', $repair->id)->orderByDesc('id')->limit(10)
            ->get(['id', 'quote_version', 'amount_pence', 'status', 'signed_name', 'signed_at', 'expires_at']);
        return view('ra.extras.signature_send', compact('repair', 'quote', 'displays', 'recent'));
    }

    public function request(Request $r)
    {
        [$shop, $branches] = $this->access->actor($r->user());
        $d = $r->validate(['display_id' => 'required|integer', 'repair_id' => 'required|integer', 'quote_version_id' => 'required|integer']);
        return response()->json($this->sig->request($shop, $branches->all(), (int) $r->user()->id, (int) $d['display_id'], (int) $d['repair_id'], (int) $d['quote_version_id']), 201);
    }

    public function show(Request $r, int $id)
    {
        [$shop, $branches] = $this->access->actor($r->user());
        return response()->json($this->sig->show($shop, $branches->all(), $id));
    }

    public function cancel(Request $r, int $id)
    {
        [$shop, $branches] = $this->access->actor($r->user());
        $this->sig->cancel($shop, $branches->all(), (int) $r->user()->id, $id);
        return response()->json(['request_id' => $id, 'status' => 'cancelled']);
    }

    // ---- Display device (bearer device token, no session) ----

    public function devicePair(Request $r)
    {
        $d = $r->validate(['pairing_code' => 'required|string|max:12']);
        return response()->json($this->sig->completePairing($d['pairing_code']), 201);
    }

    public function deviceCurrent(Request $r)
    {
        $display = $this->sig->display($r->bearerToken());
        return response()->json(['display' => ['id' => (int) $display->id, 'name' => $display->name], 'request' => $this->sig->current($display)])
            ->header('Cache-Control', 'no-store');
    }

    public function deviceSign(Request $r, int $id)
    {
        $display = $this->sig->display($r->bearerToken());
        $d = $r->validate(['signature' => 'required|string|max:300000', 'signed_name' => 'nullable|string|max:160',
            'quote_version' => 'required|integer', 'terms_sha256' => 'required|string|size:64']);
        return response()->json($this->sig->sign($display, $id, $d));
    }
}
