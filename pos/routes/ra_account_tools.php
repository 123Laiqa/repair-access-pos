<?php

use App\Http\Controllers\RaAccountToolsController as C;
use Illuminate\Support\Facades\Route;

// Account tools and named staff roles (account-tools and staff-roles switches, off by default).
Route::middleware(['auth', 'throttle:120,1,ra-account-tools'])->group(function () {
    Route::get('/pos/my/profile', [C::class, 'profile'])->name('ra.my.profile');
    Route::post('/pos/my/profile', [C::class, 'saveProfile'])->name('ra.my.profile.save');
    Route::get('/pos/my/commission', [C::class, 'commission'])->name('ra.my.commission');
    Route::get('/pos/staff/rules', [C::class, 'rules'])->name('ra.shop-rules');
    Route::post('/pos/staff/rules/two-step', [C::class, 'saveTwoStep'])->name('ra.shop-rules.two-step');
    Route::post('/pos/staff/rules/deposit', [C::class, 'saveDeposit'])->name('ra.shop-rules.deposit');
    Route::get('/pos/staff/roles', [C::class, 'roles'])->name('ra.staff-roles');
    Route::get('/pos/staff/roles/new', [C::class, 'role'])->name('ra.staff-roles.new');
    Route::get('/pos/staff/roles/{role}', [C::class, 'role'])->whereNumber('role')->name('ra.staff-roles.edit');
    Route::post('/pos/staff/roles/{role?}', [C::class, 'saveRole'])->whereNumber('role')->name('ra.staff-roles.save');
    Route::post('/pos/staff/roles/{role}/delete', [C::class, 'deleteRole'])->whereNumber('role')->name('ra.staff-roles.delete');
    Route::post('/pos/staff/{user}/role', [C::class, 'assign'])->whereNumber('user')->name('ra.staff-roles.assign');
});
