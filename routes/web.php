<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MinerController;
use App\Http\Controllers\MinerPoolController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('miners', [MinerController::class, 'index'])->name('miners.index');
    Route::get('miners/create', [MinerController::class, 'create'])->name('miners.create');
    Route::post('miners', [MinerController::class, 'store'])->name('miners.store');
    Route::get('miners/{miner}', [MinerController::class, 'show'])
        ->whereNumber('miner')
        ->can('view', 'miner')
        ->name('miners.show');
    Route::patch('miners/{miner}/pool', [MinerPoolController::class, 'update'])
        ->whereNumber('miner')
        ->middleware('throttle:pool-changes')
        ->can('update', 'miner')
        ->name('miners.pool.update');
});

require __DIR__.'/settings.php';
