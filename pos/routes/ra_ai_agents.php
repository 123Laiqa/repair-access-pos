<?php

use App\Http\Controllers\RaAiAgentController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('admin/ai-agents')->controller(RaAiAgentController::class)->group(function () {
    Route::get('/', 'index')->name('ra.admin.ai-agents');
    Route::post('/', 'save')->middleware('throttle:20,1')->name('ra.admin.ai-agents.save');
    Route::post('/export', 'export')->middleware('throttle:30,1')->name('ra.admin.ai-agents.export');
});
