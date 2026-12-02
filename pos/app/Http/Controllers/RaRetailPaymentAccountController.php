<?php

namespace App\Http\Controllers;

use App\Services\RaRetailTenderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RaRetailPaymentAccountController extends Controller
{
    private function shop(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $user->ra_shop_id;
    }

    private function sale(Request $request, int $id, RaRetailTenderService $service): object
    {
        $shop = $this->shop($request);
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($sale, 404);
        $service->authorizeActor($shop, (int) $sale->ra_branch_id, (int) $request->user()->id);
        return $sale;
    }

    public function show(Request $request, int $sale, RaRetailTenderService $service)
    {
        $sale = $this->sale($request, $sale, $service);
        $summary = $service->current((int) $sale->ra_shop_id, (int) $sale->id);
        abort_unless($summary !== null, 404, 'This sale uses the original fully paid receipt.');
        $paymentToken = (string) Str::uuid();
        return response()->view('ra.operations.payment_account', compact('sale', 'summary', 'paymentToken'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function storePayment(Request $request, int $sale, RaRetailTenderService $service)
    {
        abort_unless(config('ra_financial.actions_enabled', false), 403, 'Financial recording actions are currently disabled.');
        $sale = $this->sale($request, $sale, $service);
        $data = $request->validate(['payment_token' => 'required|uuid', 'tenders' => 'present|array|max:10',
            'confirmed_received' => 'required|accepted']);
        $tenders = $service->normalize($data['tenders']);
        $eventId = $service->recordPayment((int) $sale->ra_shop_id, (int) $sale->id,
            (int) $request->user()->id, $data['payment_token'], $tenders);
        if ($request->expectsJson()) return response()->json(['sale_id' => (int) $sale->id,
            'payment_event_id' => $eventId, 'status' => 'recorded', 'external_transfer_performed' => false,
            'receipt_url' => route('ra.payment-events.show', $eventId)]);
        return redirect()->route('ra.payment-events.show', $eventId)->with('message', 'Payment recorded against the original invoice.');
    }

    public function event(Request $request, int $event, RaRetailTenderService $service)
    {
        $shop = $this->shop($request);
        $event = DB::table('ra_retail_payment_events')->where('ra_shop_id', $shop)->where('id', $event)->first();
        abort_unless($event, 404);
        $sale = $this->sale($request, (int) $event->ra_sale_id, $service);
        $document = $service->eventDocument($shop, (int) $event->id);
        return response()->view('ra.operations.payment_event', compact('event', 'sale', 'document'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function credit(Request $request, int $credit, RaRetailTenderService $service)
    {
        $shop = $this->shop($request);
        $credit = DB::table('ra_retail_account_credits')->where('ra_shop_id', $shop)->where('id', $credit)->first();
        abort_unless($credit, 404);
        $sale = $this->sale($request, (int) $credit->ra_sale_id, $service);
        $document = $service->creditDocument($shop, (int) $credit->id);
        return response()->view('ra.operations.account_credit', compact('credit', 'sale', 'document'))
            ->header('Cache-Control', 'no-store, private');
    }
}
