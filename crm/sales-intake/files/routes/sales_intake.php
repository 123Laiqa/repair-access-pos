<?php

use App\Http\Controllers\SalesIntakeController;
use Illuminate\Support\Facades\Route;

Route::get('/office/sales-intake-review', [SalesIntakeController::class, 'review'])->middleware('auth')->name('sales.intake.review');
