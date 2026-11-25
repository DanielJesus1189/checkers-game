<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WalletController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'not-blocked'])->group(function () {
    Route::get('/users/me', function (Request $request) {
        return new UserResource($request->user());
    });

    Route::put('/users/me', [UserController::class, 'updateProfile']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/wallet', [WalletController::class, 'show']);
    Route::get('/wallet/transactions', [WalletController::class, 'transactions']);
    Route::post('/wallet/deposit', [WalletController::class, 'deposit'])->middleware('throttle:wallet-deposit');
    Route::post('/wallet/withdraw', [WalletController::class, 'withdraw'])->middleware('throttle:wallet-withdraw');

    Route::apiResource('games', GameController::class)->only(['index', 'show']);

    Route::middleware('role:admin')->group(function () {
        Route::apiResource('users', UserController::class)->only(['index', 'store', 'destroy']);
    });

    Route::apiResource('users', UserController::class)->only(['show', 'update']);
});

Route::get('/settings/public', [SettingsController::class, 'show']);

Route::get('metadata', function () {
    return [
        'name' => 'DAD Worksheet API',
        'version' => '0.0.1',
    ];
});
