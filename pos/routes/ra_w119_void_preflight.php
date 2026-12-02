<?php
// W119 financial preflight is GET-only, Owner-checked in controller, and performs zero writes.
\Illuminate\Support\Facades\Route::middleware('auth')->get('/pos/financial/void-preflight/{id}', [\App\Http\Controllers\RaW119VoidPreflightController::class,'show'])->whereNumber('id')->name('ra.financial.void-preflight');
