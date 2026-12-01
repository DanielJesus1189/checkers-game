<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\WalletService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class InternalAuthController extends Controller
{
    public function __construct(private readonly WalletService $wallets) {}

    /**
     * Resolve the player's Sanctum token for the WebSocket join event.
     */
    public function verify(Request $request): JsonResponse
    {
        $user = Auth::guard('sanctum')->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        if ($user->blocked) {
            throw new AuthorizationException('This account is blocked.');
        }

        return response()->json([
            'data' => [
                'id' => $user->id,
                'nickname' => $user->nickname,
                'role' => $user->role->value,
                'rank' => (int) $user->rank,
                'balance' => $this->wallets->balanceFor($user),
                'blocked' => false,
            ],
        ]);
    }
}
