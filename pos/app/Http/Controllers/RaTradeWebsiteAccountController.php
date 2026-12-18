<?php

namespace App\Http\Controllers;

use App\Services\RaTradeWebsite;
use App\Services\StorefrontRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Website: trade account status, application, trade prices and pay-on-account orders for the signed-in account. */
final class RaTradeWebsiteAccountController
{
    public function __construct(private RaTradeWebsite $trade, private StorefrontAccountController $accounts) {}

    private function account(Request $request): object
    {
        abort_unless(RaTradeWebsite::accountsEnabled(), 404);
        return $this->accounts->verifiedAccount($request);
    }

    private function reply(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request): JsonResponse
    {
        $account = $this->account($request);
        return $this->reply(RaTradeWebsite::present(RaTradeWebsite::buyer(StorefrontRequests::shop(), (int) $account->id)));
    }

    public function apply(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $d = $request->validate(['company_name' => 'required|string|max:160', 'company_number' => 'nullable|string|max:20',
            'vat_number' => 'nullable|string|max:32', 'contact_name' => 'required|string|max:100', 'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:300', 'note' => 'nullable|string|max:500']);
        $buyer = $this->trade->apply(StorefrontRequests::shop(), $account, $d);
        return $this->reply(RaTradeWebsite::present($buyer), 201);
    }

    public function prices(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $shop = StorefrontRequests::shop();
        return $this->reply($this->trade->prices($shop, RaTradeWebsite::buyer($shop, (int) $account->id)));
    }

    public function order(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $d = $request->validate(['items' => 'required|array|min:1|max:200', 'items.*.id' => 'required|string|max:40',
            'items.*.quantity' => 'required|integer|min:1|max:9999', 'po_reference' => 'nullable|string|max:60', 'note' => 'nullable|string|max:500']);
        $shop = StorefrontRequests::shop();
        $o = $this->trade->order($shop, StorefrontRequests::branch(), RaTradeWebsite::buyer($shop, (int) $account->id), $d);
        return $this->reply(['order' => ['reference' => $o->reference, 'status' => $o->status, 'subtotalExVat' => $o->subtotal_ex_vat_pence / 100,
            'vat' => $o->vat_pence / 100, 'total' => $o->total_pence / 100, 'payment' => 'on_account']], 201);
    }

    private function bulk(Request $request): array
    {
        $account = $this->account($request);
        abort_unless(\App\Services\RaTradeWebsiteBulk::enabled(), 404);
        $shop = StorefrontRequests::shop();
        return [$account, $shop, RaTradeWebsite::buyer($shop, (int) $account->id)];
    }

    public function orders(Request $request): JsonResponse
    {
        [, $shop, $buyer] = $this->bulk($request);
        return $this->reply(app(\App\Services\RaTradeWebsiteBulk::class)->orders($shop, $buyer));
    }

    public function invoice(Request $request, string $reference)
    {
        [, $shop, $buyer] = $this->bulk($request);
        $inv = app(\App\Services\RaTradeWebsiteBulk::class)->invoice($shop, $buyer, $reference);
        abort_unless($inv, 404);
        return response()->view('ra.trade-website.invoice', $inv)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function bookRepairs(Request $request): JsonResponse
    {
        [$account, $shop, $buyer] = $this->bulk($request);
        $d = $request->validate(['devices' => 'required|array|min:1|max:50', 'devices.*.brand' => 'required|string|max:100', 'devices.*.model' => 'required|string|max:130',
            'devices.*.identifier' => 'nullable|string|max:40', 'devices.*.fault' => 'required|string|min:3|max:1000', 'note' => 'nullable|string|max:500'],
            ['devices.*.brand.required' => 'Enter the make for every device.', 'devices.*.model.required' => 'Enter the model for every device.',
             'devices.*.fault.required' => 'Describe the fault for every device.', 'devices.*.fault.min' => 'Describe the fault for every device.']);
        $r = app(\App\Services\RaTradeWebsiteBulk::class)->bookRepairs($shop, StorefrontRequests::branch(), $buyer, $account, $d['devices'], $d['note'] ?? null);
        return $this->reply($r, 201);
    }

    public function repairs(Request $request): JsonResponse
    {
        [, $shop, $buyer] = $this->bulk($request);
        return $this->reply(app(\App\Services\RaTradeWebsiteBulk::class)->repairs($shop, $buyer));
    }
}
