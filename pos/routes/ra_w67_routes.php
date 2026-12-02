<?php
\Illuminate\Support\Facades\Route::middleware('auth')
    ->get('/pos/wholesale/items/{id}', [\App\Http\Controllers\RaWholesaleProductCardsController::class, 'show'])
    ->whereNumber('id')
    ->name('ra.wholesale.product.cards.show');
