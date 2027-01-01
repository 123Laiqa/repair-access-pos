<?php

use App\Http\Controllers\RaTrialSignupController as T;
use Illuminate\Support\Facades\Route;

// Public Repair Access website and free-trial signup. 404 while RA_TRIAL_SIGNUP_ENABLED is off.
Route::get('/features', [T::class, 'features'])->name('ra.site.features');
Route::get('/pricing', [T::class, 'pricing'])->name('ra.site.pricing');
Route::get('/demo', [T::class, 'demo'])->name('ra.site.demo');
Route::get('/start-trial', [T::class, 'form'])->name('ra.trial.form');
Route::post('/start-trial', [T::class, 'submit'])->middleware('throttle:ra-trial-submit')->name('ra.trial.submit');
Route::get('/start-trial/check-address', [T::class, 'checkSlug'])->middleware('throttle:ra-trial-check')->name('ra.trial.slug');
Route::get('/start-trial/check-email', [T::class, 'sent'])->name('ra.trial.sent');
Route::get('/start-trial/verify/{token}', [T::class, 'verify'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:ra-trial-verify')->name('ra.trial.verify');
Route::get('/start-trial/{signup}/payment', [T::class, 'payment'])->whereUuid('signup')->name('ra.trial.payment');
Route::post('/start-trial/{signup}/payment', [T::class, 'startPayment'])->whereUuid('signup')->middleware('throttle:ra-trial-payment')->name('ra.trial.payment.start');
Route::get('/start-trial/{signup}/test-card', [T::class, 'simulated'])->whereUuid('signup')->name('ra.trial.simulated');
Route::post('/start-trial/{signup}/test-card', [T::class, 'simulatedSubmit'])->whereUuid('signup')->middleware('throttle:ra-trial-payment')->name('ra.trial.simulated.submit');
Route::get('/start-trial/{signup}/done', [T::class, 'return'])->whereUuid('signup')->middleware('throttle:ra-trial-return')->name('ra.trial.return');
Route::get('/welcome', [T::class, 'welcome'])->middleware('auth')->name('ra.trial.welcome');

// Independent, central-host-only sales intake (off unless explicitly configured).
Route::get('/sales-enquiry', [\App\Http\Controllers\RaSalesIntakeController::class, 'form'])->middleware('throttle:30,1,sales-intake-form')->name('ra.sales.intake.form');
Route::post('/sales-enquiry', [\App\Http\Controllers\RaSalesIntakeController::class, 'submit'])->middleware('throttle:5,60,sales-intake-submit')->name('ra.sales.intake.submit');
Route::get('/sales-enquiry/received', [\App\Http\Controllers\RaSalesIntakeController::class, 'received'])->name('ra.sales.intake.received');
