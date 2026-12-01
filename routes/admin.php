<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\UserBlockController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\Admin\EnsureAdminEnabled;
use App\Http\Middleware\Admin\EnsureCanAccessAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->middleware([EnsureAdminEnabled::class, 'auth', EnsureCanAccessAdmin::class])->group(function (): void {
    Route::get('/users', [UserController::class, 'index'])->name('admin.users.index');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('admin.users.show');
    Route::post('/users/{user}/block', [UserBlockController::class, 'store'])->name('admin.users.block.store');
    Route::delete('/users/{user}/block', [UserBlockController::class, 'destroy'])->name('admin.users.block.destroy');
    Route::post('/users/{user}/impersonate', [ImpersonationController::class, 'store'])->name('admin.users.impersonation.store');
});

Route::prefix('admin')->middleware([EnsureAdminEnabled::class, 'auth'])->group(function (): void {
    Route::delete('/impersonation', [ImpersonationController::class, 'destroy'])->name('admin.impersonation.destroy');
});
