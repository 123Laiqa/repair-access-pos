<?php

use App\Http\Controllers\SalesIntakeController;
use Illuminate\Support\Facades\Route;

Route::post('v1/sales-intake', [SalesIntakeController::class, 'receive'])->middleware('throttle:120,1');
