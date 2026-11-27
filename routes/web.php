<?php

use App\Http\Controllers\ScoreboardController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::get('/login', [SessionController::class, 'create'])->middleware('guest')->name('login');
Route::post('/login', [SessionController::class, 'store'])->middleware(['guest', 'throttle:5,1']);
Route::get('/api/state', [ScoreboardController::class, 'state']);
Route::get('/{type}/{file}', [ScoreboardController::class, 'asset'])->where(['type' => 'logos|fonts', 'file' => '[A-Za-z0-9_.-]+']);
Route::get('/standings', fn () => response()->file(public_path('standings.html')));
Route::get('/round/{number?}', fn () => response()->file(public_path('round.html')))->whereNumber('number');
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::get('/admin', [ScoreboardController::class, 'edit'])->name('scoreboard.edit');
    Route::put('/api/state', [ScoreboardController::class, 'update']);
    Route::get('/api/log', [ScoreboardController::class, 'logs']);
    Route::get('/api/log.txt', [ScoreboardController::class, 'logText']);
    Route::post('/api/log/clear', [ScoreboardController::class, 'clearLogs']);
    Route::get('/api/export', [ScoreboardController::class, 'export']);
    Route::get('/api/export/{kind}.png', [ScoreboardController::class, 'snapshotPng'])->whereIn('kind', ['round', 'standings']);
    Route::get('/api/export/{kind}', [ScoreboardController::class, 'snapshot'])->whereIn('kind', ['round', 'standings']);
    Route::post('/api/reset', [ScoreboardController::class, 'reset']);
    Route::match(['post', 'delete'], '/api/logo/{id}', [ScoreboardController::class, 'logo'])->whereNumber('id');
    Route::post('/api/font', [ScoreboardController::class, 'font']);
    Route::middleware('admin')->group(function () {
        Route::get('/dashboard', fn () => view('dashboard'))->name('dashboard');
        Route::get('/dashboard/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/dashboard/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/dashboard/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/dashboard/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });
});
