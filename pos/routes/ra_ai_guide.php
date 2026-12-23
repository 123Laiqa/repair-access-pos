<?php

use App\Http\Controllers\RaAiGuideController as C;
use Illuminate\Support\Facades\Route;

// AI use and limits (ai-usage switch, off by default) and its wording in Super Admin.
Route::middleware(['auth', 'throttle:60,1,ra-ai-guide'])->group(function () {
    Route::get('/pos/ai-usage', [C::class, 'show'])->name('ra.ai-usage');
    Route::get('/admin/ai-guide', [C::class, 'edit'])->name('ra.admin.ai-guide');
    Route::post('/admin/ai-guide', [C::class, 'save'])->name('ra.admin.ai-guide.save');
});
