<?php

use App\Http\Controllers\PosLoginController;
use Illuminate\Support\Facades\Route;

// The POS tells us who has a login at a shop. Signed server call; 404 until CRM_POS_LOGINS is on.
Route::post('v1/pos-logins', [PosLoginController::class, 'receive'])->middleware('throttle:240,1');
