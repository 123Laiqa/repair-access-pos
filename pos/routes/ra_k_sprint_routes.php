<?php
\Illuminate\Support\Facades\Route::middleware(['web','auth'])->get(
    '/pos/catalog-manager/sprint-review',
    [\App\Http\Controllers\RaCatalogueSprintController::class, 'index']
)->name('ra.catalog.sprint.review');
