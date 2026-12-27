<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\BatchController;
use App\Http\Middleware\LogVisit;
use Illuminate\Support\Facades\Route;

Route::middleware(LogVisit::class)->group(function () {
    Route::get('/', [BatchController::class, 'home'])->name('home');
    Route::view('/privacy', 'privacy')->name('privacy');
    Route::view('/about', 'about')->name('about');
    Route::get('/b/{batch}', [BatchController::class, 'show'])->name('batch.show');
});

Route::post('/b', [BatchController::class, 'store'])->middleware('throttle:new-batch')->name('batch.store');

Route::prefix('/b/{batch}')->name('batch.')->scopeBindings()->group(function () {
    Route::post('/files', [BatchController::class, 'upload'])->name('upload');
    Route::post('/start', [BatchController::class, 'start'])->name('start');
    Route::get('/status', [BatchController::class, 'status'])->name('status');
    Route::post('/mark', [BatchController::class, 'mark'])->middleware('throttle:60,1')->name('mark');
    Route::post('/confirm', [BatchController::class, 'confirm'])->middleware('throttle:20,1')->name('confirm');
    Route::get('/download', [BatchController::class, 'downloadAll'])->middleware('throttle:120,1')->name('download');
    Route::delete('/', [BatchController::class, 'destroy'])->name('destroy');
    Route::get('/{photo}/download', [BatchController::class, 'download'])->whereNumber('photo')->name('photo.download');
    Route::get('/{photo}/{kind}', [BatchController::class, 'image'])->whereNumber('photo')->whereIn('kind', ['before', 'after', 'thumb'])->name('photo.image');
});

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminController::class, 'login'])->name('login');
    Route::post('/login', [AdminController::class, 'enter'])->middleware('throttle:admin-login')->name('enter');
    Route::middleware('auth')->group(function () {
        Route::get('/', [AdminController::class, 'visitors'])->name('visitors');
        Route::get('/address', [AdminController::class, 'address'])->name('address');
        Route::get('/export', [AdminController::class, 'export'])->name('export');
        Route::post('/logout', [AdminController::class, 'leave'])->name('leave');
    });
});
