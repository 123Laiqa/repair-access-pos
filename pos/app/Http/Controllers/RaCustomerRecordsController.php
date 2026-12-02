<?php

namespace App\Http\Controllers;

use App\Services\RaCustomerRecords;
use Illuminate\Http\Request;

final class RaCustomerRecordsController extends Controller
{
    public function review(Request $request)
    {
        $input = $request->isMethod('get') ? $request->old() : $request->all();
        if (!$input) return redirect()->route('ra.customers');
        return response()->view('ra.operations.customer_review', app(RaCustomerRecords::class)->review($request, $input))
            ->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, int $id)
    {
        return response()->view('ra.operations.customer_record', app(RaCustomerRecords::class)->detail($request, $id))
            ->header('Cache-Control', 'no-store, private');
    }

    public function consent(Request $request, int $id)
    {
        $result = app(RaCustomerRecords::class)->recordChoice($request, $id);
        return redirect()->route('ra.customer-records.show', $id)->with('message', $result['replayed']
            ? 'That choice was already recorded. The current choice is shown below.' : 'The customer’s stated choice was recorded.');
    }
}
