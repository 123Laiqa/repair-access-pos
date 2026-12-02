<?php

namespace App\Http\Controllers;

use App\Services\RaRetailExchangeService;
use Illuminate\Http\Request;

final class RaRetailExchangeController extends Controller
{
    public function start(Request $request, int $id)
    {
        $preview = app(RaRetailExchangeService::class)->preview($request, $id);
        return response()->view('ra.operations.exchange', ['preview' => $preview, 'confirmation' => null])
            ->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, int $id)
    {
        $confirmation = app(RaRetailExchangeService::class)->confirmation($request, $id);
        return response()->view('ra.operations.exchange', ['preview' => null, 'confirmation' => $confirmation])
            ->header('Cache-Control', 'no-store, private');
    }
}
