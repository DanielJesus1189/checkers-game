<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\UserController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/users/me', function (Request $request) {
        return new UserResource($request->user());
    });

    Route::post('logout', [AuthController::class, 'logout']);

    // Resource routes are internal for now: authenticated users only, and no
    // write operations until the roles and policies arrive in Phase 1.
    Route::apiResource('games', GameController::class)->only(['index', 'show']);
    Route::apiResource('users', UserController::class)->only(['index', 'show']);
});

Route::get('metadata', function () {
    return [
        'name' => 'DAD Worksheet API',
        'version' => '0.0.1',
    ];
});
