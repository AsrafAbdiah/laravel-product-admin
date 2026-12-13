<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

// Public: limited to 5 attempts per minute to slow down brute-force attacks.
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1')
    ->name('api.login');

// Everything else requires a valid Sanctum token. What each user may do
// is decided by policies, from their role in the current team, and by the
// token's own abilities (read-only tokens can't change anything).
Route::middleware(['auth:sanctum', 'verified', 'team', 'throttle:api'])->name('api.')->group(function () {
    // Any token may log itself out, even a read-only one.
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::middleware(['auth:sanctum', 'verified', 'team', 'token.ability', 'throttle:api'])->name('api.')->group(function () {
    Route::get('/me', [AuthController::class, 'me'])->name('me');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::apiResource('categories', CategoryController::class);

    // Declared before the resource routes so "bulk", "export" and "trash" are not mistaken for a product id.
    Route::delete('/products/bulk', [ProductController::class, 'bulkDestroy'])->name('products.bulk-destroy');
    Route::get('/products/export', [ProductController::class, 'export'])->name('products.export');
    Route::get('/products/trash', [ProductController::class, 'trash'])->name('products.trash');
    Route::post('/products/import', [ProductController::class, 'import'])->name('products.import');

    // withTrashed() lets route model binding find soft-deleted products.
    Route::patch('/products/{product}/restore', [ProductController::class, 'restore'])->withTrashed()->name('products.restore');
    Route::delete('/products/{product}/force', [ProductController::class, 'forceDestroy'])->withTrashed()->name('products.force-destroy');
    Route::get('/products/{product}/stock-movements', [ProductController::class, 'stockMovements'])->withTrashed()->name('products.stock-movements');
    Route::post('/products/{product}/stock-adjustments', [ProductController::class, 'adjustStock'])->name('products.stock-adjustments');

    Route::apiResource('products', ProductController::class);
});
