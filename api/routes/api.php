<?php

use App\Http\Controllers\AdminLedgerController;
use App\Http\Controllers\AdminLogController;
use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\AdminStatsController;
use App\Http\Controllers\AdminTournamentController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\InternalAuthController;
use App\Http\Controllers\InternalGameController;
use App\Http\Controllers\InternalTournamentController;
use App\Http\Controllers\LeaderboardController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\PlayerTournamentController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TournamentController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::get('/games', [GameController::class, 'index']);
Route::get('/games/{game}', [GameController::class, 'show']);
Route::get('/tournaments', [TournamentController::class, 'index']);
Route::get('/tournaments/{tournament}', [TournamentController::class, 'show']);
Route::get('/leaderboard', [LeaderboardController::class, 'index']);
Route::get('/players/{user}', [PlayerController::class, 'show']);
Route::get('/settings/public', [SettingsController::class, 'show']);

Route::middleware(['auth:sanctum', 'not-blocked'])->group(function () {
    Route::get('/users/me', [UserController::class, 'me']);
    Route::get('/users/me/games', [GameController::class, 'history']);
    Route::get('/users/me/tournaments', [PlayerTournamentController::class, 'myTournaments']);
    Route::put('/users/me', [UserController::class, 'updateProfile']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::prefix('files')->group(function () {
        Route::post('userphoto', [FileController::class, 'uploadUserPhoto']);
    });
    Route::patch('/users/{user}/photo-url', [UserController::class, 'patchPhotoURL']);
    Route::apiResource('users', UserController::class)->only(['show', 'update']);

    Route::get('/wallet', [WalletController::class, 'show']);
    Route::get('/wallet/transactions', [WalletController::class, 'transactions']);
    Route::post('/wallet/deposit', [WalletController::class, 'deposit'])->middleware('throttle:wallet-deposit');
    Route::post('/wallet/withdraw', [WalletController::class, 'withdraw'])->middleware('throttle:wallet-withdraw');

    Route::post('/tournaments/{tournament}/join', [PlayerTournamentController::class, 'join']);
    Route::delete('/tournaments/{tournament}/join', [PlayerTournamentController::class, 'leave']);

    Route::post('/games', [GameController::class, 'store']);
    Route::put('/games/{game}', [GameController::class, 'update']);
    Route::patch('/games/{game}', [GameController::class, 'update']);
    Route::delete('/games/{game}', [GameController::class, 'destroy']);

    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/users', [AdminUserController::class, 'index']);
        Route::post('/admin/users', [AdminUserController::class, 'store']);
        Route::get('/admin/users/{user}', [AdminUserController::class, 'show'])->withTrashed();
        Route::patch('/admin/users/{user}/block', [AdminUserController::class, 'block'])->withTrashed();
        Route::patch('/admin/users/{user}/unblock', [AdminUserController::class, 'unblock'])->withTrashed();
        Route::patch('/admin/users/{user}/role', [AdminUserController::class, 'role'])->withTrashed();
        Route::patch('/admin/users/{user}/note', [AdminUserController::class, 'note'])->withTrashed();
        Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy'])->withTrashed();
        Route::post('/admin/users/{user}/restore', [AdminUserController::class, 'restore'])->withTrashed();

        Route::get('/admin/settings', [AdminSettingsController::class, 'index']);
        Route::put('/admin/settings', [AdminSettingsController::class, 'update']);
        Route::get('/admin/logs', [AdminLogController::class, 'index']);
        Route::get('/admin/stats', [AdminStatsController::class, 'index']);
        Route::get('/admin/ledger', [AdminLedgerController::class, 'index']);
        Route::get('/admin/ledger/export', [AdminLedgerController::class, 'export']);
        Route::get('/admin/ledger/reconciliation', [AdminLedgerController::class, 'reconciliation']);
        Route::get('/admin/transactions/{transactionId}', [AdminLedgerController::class, 'show'])->whereNumber('transactionId');

        Route::post('/admin/tournaments', [AdminTournamentController::class, 'store']);
        Route::put('/admin/tournaments/{tournament}', [AdminTournamentController::class, 'update']);
        Route::post('/admin/tournaments/{tournament}/start', [AdminTournamentController::class, 'start']);
        Route::post('/admin/tournaments/{tournament}/cancel', [AdminTournamentController::class, 'cancel']);
    });
});

Route::middleware('service.token')->group(function () {
    Route::get('/internal/auth/verify', [InternalAuthController::class, 'verify']);
    Route::post('/internal/games', [InternalGameController::class, 'store']);
    Route::post('/internal/games/{uuid}/finish', [InternalGameController::class, 'finish']);
    Route::post('/internal/games/{uuid}/cancel', [InternalGameController::class, 'cancel']);
    Route::get('/internal/tournament-events', [InternalTournamentController::class, 'tournamentEvents']);
    Route::get('/internal/tournaments/{tournament}/next-matches', [InternalTournamentController::class, 'nextMatches']);
    Route::post('/internal/tournaments/{tournament}/matches/{match}/game', [InternalTournamentController::class, 'linkGame']);
    Route::post('/internal/tournaments/{tournament}/matches/{match}/walkover', [InternalTournamentController::class, 'walkover']);
});

Route::get('/metadata', function () {
    return [
        'name' => 'DAD Worksheet API',
        'version' => '0.0.1',
    ];
});
