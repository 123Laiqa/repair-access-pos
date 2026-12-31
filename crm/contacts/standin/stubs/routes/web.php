<?php

use App\Http\Controllers\ClientController;
use App\Models\Ticket;
use Illuminate\Support\Facades\Route;

Route::get('/login', fn () => 'sign in')->name('login');
Route::middleware('auth')->group(function () {
    foreach (['dashboard' => '/', 'chat' => '/chat', 'leads.index' => '/leads', 'onboarding.index' => '/onboarding', 'tips.index' => '/tips', 'work.index' => '/work', 'delivery.index' => '/delivery', 'growth.index' => '/growth',
        'releases.index' => '/releases', 'tickets.index' => '/tickets', 'tickets.create' => '/tickets/new', 'renewals.index' => '/renewals', 'finance.index' => '/finance', 'hr.index' => '/people', 'reports.index' => '/reports',
        'admin.users' => '/admin/users', 'admin.integrations' => '/admin/integrations', 'admin.payments' => '/admin/payments', 'admin.google_ads' => '/admin/google-ads', 'admin.features' => '/admin/features', 'admin.audit' => '/admin/audit',
        'sounds.admin' => '/admin/sounds', 'security' => '/account/security'] as $name => $path) Route::get($path, fn () => view('stub'))->name($name);
    Route::post('/logout', fn () => back())->name('logout');
    Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('/clients/new', [ClientController::class, 'create'])->middleware('can.crm:clients.create')->name('clients.create');
    Route::post('/clients', [ClientController::class, 'store'])->middleware('can.crm:clients.create')->name('clients.store');
    Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    Route::middleware('can.crm:clients.edit')->group(function () {
        Route::get('/clients/{client}/edit', [ClientController::class, 'edit'])->name('clients.edit');
        Route::put('/clients/{client}', [ClientController::class, 'update'])->name('clients.update');
        Route::post('/clients/{client}/contacts', [ClientController::class, 'addContact'])->name('clients.contacts');
    });
    Route::get('/tickets/{ticket}', function (Ticket $ticket) {
        abort_unless(Ticket::query()->visibleTo(auth()->user())->whereKey($ticket->id)->exists(), 404);
        return view('tickets.show', ['ticket' => $ticket]);
    })->name('tickets.show');
});
