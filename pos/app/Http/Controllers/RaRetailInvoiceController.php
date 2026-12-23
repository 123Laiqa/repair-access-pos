<?php

namespace App\Http\Controllers;

use App\Services\RaRetailInvoiceLedger;
use Illuminate\Http\Request;

final class RaRetailInvoiceController extends Controller
{
    public function index(Request $request)
    {
        $data = app(RaRetailInvoiceLedger::class)->listing($request);
        $tools = \App\Services\Customers\RaPayMethods::enabled((int) $request->user()->ra_shop_id);
        return response()->view('ra.operations.invoices', $data + ['insights' => $tools ? app(RaRetailInvoiceLedger::class)->insights($request) : null])
            ->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, int $id)
    {
        return response()->view('ra.operations.invoice_detail', [
            'payLabels' => \App\Services\Customers\RaPayMethods::forSale($id),
            'invoice' => app(RaRetailInvoiceLedger::class)->detail($request, $id),
        ])->header('Cache-Control', 'no-store, private');
    }
}
