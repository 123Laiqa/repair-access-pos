<?php

use App\Http\Controllers\AskAiController as A;
use Illuminate\Support\Facades\Route;

// Our AI server collects questions and posts answers with its own token (only the fingerprint is stored here).
Route::post('v1/ask-ai/claim', [A::class, 'claim'])->middleware('throttle:60,1');
Route::post('v1/ask-ai/{id}/answer', [A::class, 'answer'])->whereNumber('id')->middleware('throttle:60,1');
