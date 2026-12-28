<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

// Galleria dei componenti comuni: solo in sviluppo e nei test.
if (app()->environment('local', 'testing')) {
    Route::inertia('componenti', 'componenti')->name('components');
}

require __DIR__.'/settings.php';
