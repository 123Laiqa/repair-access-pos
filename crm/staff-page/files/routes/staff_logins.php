<?php

use App\Http\Controllers\StaffLoginController as S;
use Illuminate\Support\Facades\Route;

// One staff member's access, sign-in and work mailbox.
Route::middleware(['auth', 'can.crm:admin.users'])->prefix('/admin/staff')->group(function () {
    Route::post('/', [S::class, 'store'])->middleware('throttle:20,1')->name('admin.staff.store');
    Route::get('/{user}', [S::class, 'show'])->whereNumber('user')->name('admin.staff');
    Route::post('/{user}/reset-link', [S::class, 'resetLink'])->whereNumber('user')->middleware('throttle:10,1')->name('admin.staff.reset');
    Route::post('/{user}/password', [S::class, 'password'])->whereNumber('user')->middleware('throttle:10,1')->name('admin.staff.password');
    Route::post('/{user}/emails', [S::class, 'addEmail'])->whereNumber('user')->middleware('throttle:20,1')->name('admin.staff.emails');
    Route::delete('/{user}/emails/{id}', [S::class, 'removeEmail'])->whereNumber(['user', 'id'])->name('admin.staff.emails.remove');
    Route::post('/{user}/mailbox', [S::class, 'mailbox'])->whereNumber('user')->middleware('throttle:10,1')->name('admin.staff.mailbox');
});
