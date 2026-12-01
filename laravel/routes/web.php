<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\PassengerController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

Route::get('/', fn() => Auth::check() ? redirect()->route(Auth::user()->role . '.dashboard') : redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::view('/login', 'auth.login')->name('login');
    Route::view('/register', 'auth.register')->name('register');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/change-password', [AuthController::class, 'changePasswordForm'])->name('password.change');
    Route::post('/change-password', [AuthController::class, 'changePassword'])->name('password.update');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::prefix('passenger')->name('passenger.')->middleware(['auth', 'role:passenger'])->group(function () {
    Route::get('/dashboard', [PassengerController::class, 'index'])->name('dashboard');
    Route::post('/fare-logs', [PassengerController::class, 'storeFareLog'])->name('fare-logs.store');
});
Route::prefix('driver')->name('driver.')->middleware(['auth', 'role:driver'])->group(function () {
    Route::get('/dashboard', [DriverController::class, 'index'])->name('dashboard');
    Route::post('/fare-logs', [DriverController::class, 'storeFareLog'])->name('fare-logs.store');
});
Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/dashboard', [AdminController::class, 'index'])->name('dashboard');
    Route::put('/fare-matrix', [AdminController::class, 'saveMatrix'])->name('fare-matrix.update');
    Route::resource('/routes', AdminController::class)->only(['store', 'update', 'destroy']);
    Route::post('/users', [AdminController::class, 'createAccount'])->name('users.store');
    Route::put('/users/{user}', [AdminController::class, 'updateAccount'])->name('users.update');
    Route::patch('/users/{user}/status', [AdminController::class, 'toggleAccount'])->name('users.status');
    Route::get('/reports.csv', [AdminController::class, 'export'])->name('reports.export');
});
