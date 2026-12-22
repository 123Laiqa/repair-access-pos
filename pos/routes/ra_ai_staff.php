<?php

use App\Http\Controllers\RaAiStaffStatusController as C;
use Illuminate\Support\Facades\Route;

// Read-only job status for the staff helper on the VPS. Off until a Super Admin saves a token fingerprint and switches it on.
Route::get('/api/v1/ai-staff/job-status', [C::class, 'show'])->middleware('throttle:'.config('ra_ai_staff.per_minute').',1,ra-ai-staff')->name('ra.api.v1.ai-staff.job-status');
Route::middleware('auth')->controller(C::class)->prefix('admin/ai-staff')->name('ra.admin.ai-staff')->group(function () {
    Route::get('/', 'page');
    Route::post('/token', 'token')->middleware('throttle:10,1,ra-ai-staff-admin')->name('.token');
    Route::post('/switch', 'toggle')->middleware('throttle:10,1,ra-ai-staff-admin')->name('.switch');
});
