<?php

use App\Http\Controllers\RaAgentChatController as C;
use Illuminate\Support\Facades\Route;

// The new Repair Agent chat (owner approved the design, 24 Dec 2026). Every address answers 404 for shops it is not on for.
Route::middleware('auth')->prefix('pos/agent')->controller(C::class)->name('ra.agent')->group(function () {
    Route::get('/', 'show')->middleware('throttle:120,1,ra-agent');
    Route::get('/state', 'state')->middleware('throttle:90,1,ra-agent-state')->name('.state');
    Route::get('/pages', 'pages')->middleware('throttle:60,1,ra-agent-pages')->name('.pages');
    Route::post('/messages', 'send')->middleware('throttle:30,1,ra-agent-send')->name('.send');
    Route::post('/messages/step', 'step')->middleware('throttle:120,1,ra-agent-step')->name('.step');
    // Eva's own tables (RA_EVA_TABLES_SHOPS). Open on a look-only phone too: the owner allowed changes made from her tables there (2 Jan 2027).
    Route::post('/table', 'table')->middleware('throttle:90,1,ra-agent-table')->name('.table');
    Route::post('/table/ask', 'tableAsk')->middleware('throttle:60,1,ra-agent-table-ask')->name('.table.ask');
    Route::post('/table/save', 'tableSave')->middleware('throttle:30,1,ra-agent-table-save')->name('.table.save');
    Route::post('/jobs/{id}', 'job')->whereNumber('id')->middleware('throttle:30,1,ra-agent-jobs')->name('.job');
    Route::post('/file', 'file')->middleware('throttle:15,1,ra-agent-file')->name('.file');
    Route::post('/payment', 'payment')->middleware('throttle:10,1,ra-agent-payment')->name('.payment');
    Route::get('/template', 'template')->middleware('throttle:30,1,ra-agent-template')->name('.template');
    Route::post('/files/{id}', 'files')->whereNumber('id')->middleware('throttle:120,1,ra-agent-files')->name('.files');
    Route::get('/files/{id}/download', 'template')->whereNumber('id')->middleware('throttle:30,1,ra-agent-template')->name('.files.download');
    Route::post('/stock/{id}', 'load')->whereNumber('id')->middleware('throttle:15,1,ra-agent-load')->name('.load');
    Route::post('/cards/{id}', 'decide')->whereNumber('id')->middleware('throttle:30,1,ra-agent-cards')->name('.decide');
    Route::post('/task', 'task')->middleware('throttle:60,1,ra-agent-task')->name('.task');
    Route::post('/view', 'view')->middleware('throttle:60,1,ra-agent-view')->name('.view');
    Route::get('/usage', 'usage')->middleware('throttle:60,1,ra-agent-usage')->name('.usage');
    Route::post('/usage', 'saveUsage')->middleware('throttle:60,1,ra-agent-usage-save')->name('.usage.save');
});
