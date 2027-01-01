<?php
// Admin MFA and shop-approved support access.
use App\Http\Controllers\RaMfaController as M;
use App\Http\Controllers\RaSupportAccessController as S;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/account/two-step/setup', [M::class, 'setup'])->name('ra.mfa.setup');
    Route::post('/account/two-step/setup', [M::class, 'saveSetup'])->middleware('throttle:20,1')->name('ra.mfa.setup.save');
    Route::post('/account/two-step/later', [M::class, 'later'])->middleware('throttle:20,1')->name('ra.mfa.later');
    Route::get('/account/two-step/codes', [M::class, 'codes'])->name('ra.mfa.codes');
    Route::get('/account/two-step', [M::class, 'challenge'])->name('ra.mfa.challenge');
    Route::post('/account/two-step', [M::class, 'verify'])->middleware('throttle:20,1')->name('ra.mfa.verify');
    Route::post('/pos/staff/{userId}/reset-two-step', [M::class, 'reset'])->whereNumber('userId')->name('ra.mfa.reset');

    Route::get('/pos/support-access', [S::class, 'index'])->name('ra.support_access');
    Route::post('/pos/support-access/{grant}/decide', [S::class, 'decide'])->whereNumber('grant')->name('ra.support_access.decide');
    Route::post('/pos/support-access/{grant}/revoke', [S::class, 'revoke'])->whereNumber('grant')->name('ra.support_access.revoke');
});
// CRM → POS (HMAC-signed server calls) and the signed staff handoff.
Route::post('/api/v1/support-access/requests', [S::class, 'apiRequest'])->middleware('throttle:60,1')->name('ra.support_access.api.request');
Route::get('/api/v1/support-access/requests/{key}', [S::class, 'apiStatus'])->middleware('throttle:120,1')->name('ra.support_access.api.status');
Route::get('/support-access/enter', [S::class, 'enter'])->middleware('throttle:30,1')->name('ra.support_access.enter');

// Sign-in addresses and password reset.
Route::middleware('auth')->group(function () {
    Route::get('/account/sign-in-emails', [\App\Http\Controllers\RaAccountController::class, 'emails'])->name('ra.account.emails');
    Route::post('/account/sign-in-emails', [\App\Http\Controllers\RaAccountController::class, 'addEmail'])->middleware('throttle:10,1')->name('ra.account.emails.add');
    Route::post('/account/sign-in-emails/{id}/remove', [\App\Http\Controllers\RaAccountController::class, 'removeEmail'])->whereNumber('id')->middleware('throttle:10,1')->name('ra.account.emails.remove');
});
Route::get('/account/sign-in-emails/verify/{token}', [\App\Http\Controllers\RaAccountController::class, 'verifyEmail'])->middleware('throttle:20,1')->name('ra.account.emails.verify');
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [\App\Http\Controllers\RaAccountController::class, 'forgotForm'])->name('ra.password.request');
    Route::post('/forgot-password', [\App\Http\Controllers\RaAccountController::class, 'sendReset'])->middleware('throttle:10,1')->name('ra.password.email');
    Route::get('/reset-password/{token}', [\App\Http\Controllers\RaAccountController::class, 'resetForm'])->name('ra.password.reset');
    Route::post('/reset-password', [\App\Http\Controllers\RaAccountController::class, 'reset'])->middleware('throttle:10,1')->name('ra.password.update');
});

// Owner-approved 9 Dec 2026: seven-day authenticator setup window for new shop accounts. Super Admin only.
Route::middleware('auth')->group(function () {
    Route::get('/admin/authenticator-setup-window', [\App\Http\Controllers\RaMfaDeferralController::class, 'index'])->name('ra.admin.mfa_windows');
    Route::post('/admin/authenticator-setup-window', [\App\Http\Controllers\RaMfaDeferralController::class, 'grant'])->middleware('throttle:30,1')->name('ra.admin.mfa_windows.grant');
    Route::post('/admin/authenticator-setup-window/{id}/end', [\App\Http\Controllers\RaMfaDeferralController::class, 'revoke'])->whereNumber('id')->name('ra.admin.mfa_windows.revoke');
});

// 0815: trusted devices and "Sign out everywhere".
Route::middleware('auth')->group(function () {
    // The menu's "Find a page" list. Under /account so it also works on the Super Admin address.
    Route::get('/account/find-pages', fn (\Illuminate\Http\Request $r) => response()->json(['items' => \App\Services\RaSearchIndex::for($r->user()), 'terms' => config('ra_search.terms')])
        ->header('Cache-Control', 'private, no-store'))->middleware('throttle:120,1,ra-find-pages')->name('ra.find_pages');
    Route::get('/account/devices', [\App\Http\Controllers\RaSignInDevicesController::class, 'index'])->name('ra.account.devices');
    Route::post('/account/devices/{id}/revoke', [\App\Http\Controllers\RaSignInDevicesController::class, 'revoke'])->whereNumber('id')->middleware('throttle:20,1')->name('ra.account.devices.revoke');
    Route::post('/account/sign-out-everywhere', [\App\Http\Controllers\RaSignInDevicesController::class, 'everywhere'])->middleware('throttle:10,1')->name('ra.account.signout_everywhere');
});

// Eva's training page in the CRM: signed server calls, 404 until RA_EVA_TRAINING is on.
Route::prefix('/api/v1/eva-training')->middleware('throttle:120,1')->controller(\App\Http\Controllers\RaEvaTrainingController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/start', 'start');
    Route::post('/end', 'end');
    Route::post('/lessons', 'add');
    Route::post('/lessons/{lesson}', 'change')->whereNumber('lesson');
    Route::post('/lessons/{lesson}/delete', 'delete')->whereNumber('lesson');
});

// Work mailboxes for our own team, from the CRM's staff page: signed server calls, 404 until RA_STAFF_MAILBOXES is on.
Route::prefix('/api/v1/staff-mailboxes')->middleware('throttle:20,1')->controller(\App\Http\Controllers\RaStaffMailboxController::class)->group(function () {
    Route::post('/', 'create');
    Route::post('/password', 'password');
});

// Dedicated CRM owner handover. This machine endpoint grants only a short-lived navigation code;
// browser redemption is subject to the native Super Admin authentication, MFA and CSRF.
Route::post('/admin/crm-handover/issue', [\App\Http\Controllers\RaCrmSuperAdminController::class, 'issue'])
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
    ->middleware('throttle:10,1')->name('ra.crm-super-admin.issue');
Route::middleware(['auth', 'throttle:10,1'])->group(function () {
    Route::get('/admin/crm-handover', [\App\Http\Controllers\RaCrmSuperAdminController::class, 'enter'])->name('ra.crm-super-admin.enter');
    Route::post('/admin/crm-handover', [\App\Http\Controllers\RaCrmSuperAdminController::class, 'consume'])->name('ra.crm-super-admin.consume');
});
