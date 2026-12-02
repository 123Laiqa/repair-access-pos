<?php

namespace App\Http\Controllers;

use App\Services\RaRetailInvoiceLedger;
use Illuminate\Http\Request;

final class RaRetailInvoiceController extends Controller
{
    public function index(Request $request)
    {
        return response()->view('ra.operations.invoices', app(RaRetailInvoiceLedger::class)->listing($request))
            ->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, int $id)
    {
        return response()->view('ra.operations.invoice_detail', [
            'invoice' => app(RaRetailInvoiceLedger::class)->detail($request, $id),
        ])->header('Cache-Control', 'no-store, private');
    }
}
