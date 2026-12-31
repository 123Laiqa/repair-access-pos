<?php

use App\Http\Controllers\{RaConnectedAppsController as Pages, RaConnectorController as Wire};
use Illuminate\Support\Facades\Route;

// The Claude connector (owner, 31 Dec 2026). Every address answers 404 until a shop is named in RA_CLAUDE_CONNECTOR_SHOPS or RA_CHATGPT_CONNECTOR_SHOPS.

// Called by the assistant's servers: no cookies, no session, known only by its key.
Route::withoutMiddleware('web')->controller(Wire::class)->group(function () {
    Route::get('/.well-known/oauth-protected-resource', 'resource')->middleware('throttle:240,1,connector-meta')->name('ra.connector.resource');
    Route::get('/.well-known/oauth-protected-resource/mcp', 'resource')->middleware('throttle:240,1,connector-meta')->name('ra.connector.resource.mcp');
    Route::get('/.well-known/oauth-authorization-server', 'server')->middleware('throttle:240,1,connector-meta')->name('ra.connector.server');
    // The assistant's servers share a few addresses, so these limits are for all shops together.
    Route::post('/mcp/register', 'register')->middleware('throttle:60,1,connector-register')->name('ra.connector.register');
    Route::post('/mcp/token', 'token')->middleware('throttle:600,1,connector-token')->name('ra.connector.token');
    Route::post('/mcp/revoke', 'revoke')->middleware('throttle:120,1,connector-revoke')->name('ra.connector.revoke');
    Route::match(['GET', 'POST', 'DELETE'], '/mcp', 'mcp')->middleware('throttle:1800,1,connector-mcp')->name('ra.connector.mcp'); // each connection has its own limit too
});

// The person's own pages.
Route::middleware('auth')->prefix('pos/connected-apps')->controller(Pages::class)->group(function () {
    Route::get('/', 'index')->name('ra.connector');
    Route::get('/authorize', 'ask')->middleware('throttle:60,1,connector-ask')->name('ra.connector.authorize');
    Route::post('/allow', 'allow')->middleware('throttle:20,1,connector-allow')->name('ra.connector.allow');
    Route::post('/switch', 'switch')->middleware('throttle:30,1,connector-switch')->name('ra.connector.switch');
    Route::post('/{id}/disconnect', 'disconnect')->whereNumber('id')->middleware('throttle:30,1,connector-end')->name('ra.connector.disconnect');
    Route::get('/waiting', 'waiting')->middleware('throttle:60,1,connector-waiting')->name('ra.connector.waiting');
    Route::get('/yes/{ref}', 'card')->where('ref', '[A-Za-z0-9-]{9}')->middleware('throttle:120,1,connector-card')->name('ra.connector.card');
    Route::post('/yes/{ref}', 'answer')->where('ref', '[A-Za-z0-9-]{9}')->middleware('throttle:60,1,connector-answer')->name('ra.connector.answer');
});
