<?php

use App\Http\Controllers\RaPrintAgentController as C;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Competitor gaps batch 9 (15 Dec 2026). Off unless RA_PRINT_AGENT=true.
Route::middleware('auth')->group(function () {
    Route::get('/pos/print-agent', [C::class, 'index'])->name('ra.print-agent');
    Route::post('/pos/print-agent/agents', [C::class, 'issue'])->middleware('throttle:10,1')->name('ra.print-agent.issue');
    Route::post('/pos/print-agent/agents/{agent}/revoke', [C::class, 'revoke'])->whereNumber('agent')->name('ra.print-agent.revoke');
    Route::get('/pos/print-agent/download', [C::class, 'script'])->name('ra.print-agent.download');
    Route::post('/pos/print-agent/test', [C::class, 'testPage'])->middleware('throttle:10,1')->name('ra.print-agent.test');
    Route::post('/pos/print-agent/sale/{sale}', [C::class, 'printSale'])->whereNumber('sale')->middleware('throttle:30,1')->name('ra.print-agent.sale');
    Route::post('/pos/print-agent/repair/{repair}', [C::class, 'printRepair'])->whereNumber('repair')->middleware('throttle:30,1')->name('ra.print-agent.repair');
});

// The agent program has no browser session; it signs each call with its own token.
Route::get('/pos/print-agent/api/jobs', [C::class, 'apiClaim'])->middleware('throttle:60,1')->name('ra.print-agent.api.claim');
Route::post('/pos/print-agent/api/jobs/{job}', [C::class, 'apiFinish'])->whereNumber('job')->withoutMiddleware(ValidateCsrfToken::class)
    ->middleware('throttle:120,1')->name('ra.print-agent.api.finish');
