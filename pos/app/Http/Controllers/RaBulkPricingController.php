<?php

namespace App\Http\Controllers;

use App\Services\RaBulkPricing;
use Illuminate\Http\Request;

final class RaBulkPricingController extends RaOperationsController
{
    private function filterInput(Request $request): array
    {
        return $request->validate([
            'target' => 'nullable|string', 'base' => 'nullable|string', 'percent' => 'nullable|numeric', 'rounding' => 'nullable|string',
            'device_type_id' => 'nullable|integer|min:1', 'brand_id' => 'nullable|integer|min:1', 'model_id' => 'nullable|integer|min:1',
            'category_id' => 'nullable|integer|min:1', 'active_only' => 'nullable|boolean',
        ]);
    }

    public function index(Request $request, RaBulkPricing $pricing)
    {
        $shop = $this->member($request, ['owner', 'manager']);
        $input = $this->filterInput($request);
        $preview = null;
        if (($input['target'] ?? null) && ($input['base'] ?? null) && isset($input['percent'])) {
            $preview = $pricing->preview($shop, $input, 25);
        }
        return view('ra.operations.bulk_pricing', ['filters' => $pricing->filters($shop), 'input' => $input, 'preview' => $preview]);
    }

    public function apply(Request $request, RaBulkPricing $pricing)
    {
        $shop = $this->member($request, ['owner', 'manager']);
        $input = $this->filterInput($request);
        $changed = $pricing->apply($shop, (int) $request->user()->id, $input);
        return redirect()->route('ra.pricing.bulk', $input)->with('message', $changed.' price(s) updated.');
    }
}
