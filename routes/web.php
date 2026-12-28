<?php

use App\Enums\Permission;
use App\Http\Controllers\Auth\PinLoginController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\RequirePasswordAfterPin;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('pin', [PinLoginController::class, 'show'])->name('pin.show');
    Route::post('pin', [PinLoginController::class, 'store'])->name('pin.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::inertia('inizio', 'start')->name('start');
    Route::post('pin/cambia', [PinLoginController::class, 'change'])->name('pin.change');
});

// Pagine dell'amministratore: ognuna dichiara il permesso che serve.
Route::middleware(['auth', RequirePasswordAfterPin::class])->group(function () {
    Route::inertia('dashboard', 'dashboard')
        ->can(Permission::ViewAllReports)
        ->name('dashboard');

    Route::middleware('can:'.Permission::ManageSettings->value)->group(function () {
        Route::get('utenti', [UserController::class, 'index'])->name('users.index');
        Route::get('utenti/nuovo', [UserController::class, 'create'])->name('users.create');
        Route::post('utenti', [UserController::class, 'store'])->name('users.store');
        Route::get('utenti/{user}', [UserController::class, 'edit'])->name('users.edit');
        Route::put('utenti/{user}', [UserController::class, 'update'])->name('users.update');
    });
});

// Galleria dei componenti comuni: solo in sviluppo e nei test.
if (app()->environment('local', 'testing')) {
    Route::inertia('componenti', 'componenti')->name('components');
}

require __DIR__.'/settings.php';
