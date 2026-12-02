<?php

use App\Http\Controllers\RaMarginEvidenceController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->post('/pos/margin-evidence/returns/{id}/resale',
    [RaMarginEvidenceController::class, 'prepareResale'])
    ->whereNumber('id')->name('ra.tax.margin.resale.prepare');
