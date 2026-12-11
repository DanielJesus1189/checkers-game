<?php

namespace App\Http\Controllers;

use App\AdminAction;
use App\Http\Requests\AdminBlockUserRequest;
use App\Http\Requests\AdminUpdateUserNoteRequest;
use App\Http\Requests\AdminUpdateUserRoleRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Resources\AdminUserResource;
use App\Http\Resources\UserResource;
use App\Models\TournamentPlayer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AdminLogger;
use App\Services\WalletService;
use App\TournamentStatus;
use App\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    public function __construct(private readonly AdminLogger $adminLogger) {}

    #[Authorize('viewAny', User::class)]
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::query()->withTrashed();

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('nickname', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }
        if ($request->filled('role')) {
            $query->where('role', $request->string('role')->toString());
        }
        if ($request->filled('blocked')) {
            $blocked = filter_var($request->input('blocked'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($blocked !== null) {
                $query->where('blocked', $blocked);
            }
        }
        if ($request->boolean('deleted')) {
            $query->onlyTrashed();
        } elseif ($request->has('deleted') && $request->input('deleted') === 'false') {
            $query->withoutTrashed();
        }
        if ($request->filled('rank_min')) {
            $query->where('rank', '>=', (int) $request->input('rank_min'));
        }
        if ($request->filled('rank_max')) {
            $query->where('rank', '<=', (int) $request->input('rank_max'));
        }
        if ($request->filled('created_from')) {
            $query->where('created_at', '>=', $request->input('created_from'));
        }
        if ($request->filled('created_to')) {
            $query->where('created_at', '<=', $request->input('created_to'));
        }

        $sort = $request->string('sort')->toString() ?: 'created_at';
        $dir = $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc';
        if (in_array($sort, ['name', 'rank', 'created_at'], true)) {
            $query->orderBy($sort, $dir);
        } elseif ($sort === 'last_activity') {
            $query->orderBy('updated_at', $dir);
        } else {
            $query->orderByDesc('created_at');
        }

        return AdminUserResource::collection($query->paginate((int) $request->integer('per_page', 15)));
    }

    #[Authorize('create', User::class)]
    public function store(StoreUserRequest $request, WalletService $wallets): JsonResponse
    {
        $user = User::create($request->safe()->only(['name', 'nickname', 'email', 'password']))->refresh();
        $wallets->walletFor($user);
        $this->adminLogger->log($request->user(), AdminAction::UserCreated->value, 'user', $user->id, ['email' => $user->email], $request);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    #[Authorize('view', 'user')]
    public function show(Request $request, User $user): JsonResponse
    {
        $walletBalance = $user->wallet?->balance ?? 0;
        $gamesPlayed = $user->gamesQuery()->where('status', 'E')->count();
        $wins = $user->gamesWon()->where('status', 'E')->count();
        $draws = $user->gamesQuery()->where('status', 'E')->whereNull('winner_id')->count();
        $losses = max(0, $gamesPlayed - $wins - $draws);
        $tournamentsCount = TournamentPlayer::query()->where('user_id', $user->id)->count();
        $latestTransactions = Transaction::query()->where('user_id', $user->id)->latest()->limit(10)->get();
        $latestGames = $user->gamesQuery()->latest('updated_at')->limit(10)->get();

        return response()->json([
            'data' => array_merge((new AdminUserResource($user))->toArray($request), [
                'wallet_balance' => $walletBalance,
                'games_played' => $gamesPlayed,
                'wins' => $wins,
                'draws' => $draws,
                'losses' => $losses,
                'tournaments_count' => $tournamentsCount,
                'latest_transactions' => $latestTransactions,
                'latest_games' => $latestGames,
            ]),
        ]);
    }

    public function block(AdminBlockUserRequest $request, User $user): JsonResponse
    {
        $admin = $request->user();
        if ($admin->id === $user->id) {
            throw ValidationException::withMessages(['user' => ['Não se pode bloquear a si próprio.']]);
        }
        if ($user->role === UserRole::Admin) {
            $activeAdmins = User::query()->where('role', UserRole::Admin)->where('blocked', false)->whereNull('deleted_at')->count();
            if ($activeAdmins <= 1) {
                throw ValidationException::withMessages(['user' => ['Não é possível bloquear o último administrador ativo.']]);
            }
        }
        $user->blocked = true;
        $user->blocked_at = now();
        $user->blocked_reason = $request->string('reason')->toString();
        $user->blocked_by = $admin->id;
        $user->save();
        $user->tokens()->delete();
        $this->adminLogger->log($admin, AdminAction::UserBlocked->value, 'user', $user->id, ['reason' => $user->blocked_reason], $request);

        return response()->json(['data' => new AdminUserResource($user->fresh())]);
    }

    public function unblock(Request $request, User $user): JsonResponse
    {
        $admin = $request->user();
        $user->blocked = false;
        $user->blocked_at = null;
        $user->blocked_reason = null;
        $user->blocked_by = null;
        $user->save();
        $this->adminLogger->log($admin, AdminAction::UserUnblocked->value, 'user', $user->id, null, $request);

        return response()->json(['data' => new AdminUserResource($user->fresh())]);
    }

    public function role(AdminUpdateUserRoleRequest $request, User $user): JsonResponse
    {
        $admin = $request->user();
        if ($admin->id === $user->id) {
            throw ValidationException::withMessages(['user' => ['Não pode alterar o seu próprio papel.']]);
        }
        $newRole = $request->string('role')->toString();
        if ($user->role === UserRole::Admin && $newRole === 'U') {
            $activeAdmins = User::query()->where('role', UserRole::Admin)->where('blocked', false)->whereNull('deleted_at')->count();
            if ($activeAdmins <= 1) {
                throw ValidationException::withMessages(['user' => ['Não é possível despromover o último administrador ativo.']]);
            }
        }
        $oldRole = $user->role?->value ?? (string) $user->role;
        $user->role = $newRole === 'A' ? UserRole::Admin : UserRole::Player;
        $user->save();
        $this->adminLogger->log($admin, AdminAction::UserRoleChanged->value, 'user', $user->id, ['old_role' => $oldRole, 'new_role' => $newRole], $request);

        return response()->json(['data' => new AdminUserResource($user->fresh())]);
    }

    public function note(AdminUpdateUserNoteRequest $request, User $user): JsonResponse
    {
        $admin = $request->user();
        $old = $user->admin_note;
        $user->admin_note = $request->input('note');
        $user->save();
        $this->adminLogger->log($admin, AdminAction::UserNoteUpdated->value, 'user', $user->id, ['old' => $old, 'new' => $user->admin_note], $request);

        return response()->json(['data' => new AdminUserResource($user->fresh())]);
    }

    #[Authorize('delete', 'user')]
    public function destroy(Request $request, User $user): Response
    {
        $admin = $request->user();
        if ($admin->id === $user->id) {
            throw ValidationException::withMessages(['user' => ['Não se pode eliminar a si próprio.']]);
        }
        if ($user->role === UserRole::Admin) {
            $activeAdmins = User::query()->where('role', UserRole::Admin)->where('blocked', false)->whereNull('deleted_at')->count();
            if ($activeAdmins <= 1) {
                throw ValidationException::withMessages(['user' => ['Não é possível eliminar o último administrador ativo.']]);
            }
        }
        $hasGameInProgress = $user->gamesQuery()->whereIn('status', ['PE', 'PL'])->exists();
        if ($hasGameInProgress) {
            throw ValidationException::withMessages(['user' => ['O utilizador tem um jogo em curso; bloqueie-o em vez de o eliminar.']]);
        }
        $hasActiveTournament = TournamentPlayer::query()->where('user_id', $user->id)
            ->whereHas('tournament', fn ($q) => $q->whereNotIn('status', [TournamentStatus::Finished->value, TournamentStatus::Cancelled->value]))
            ->exists();
        if ($hasActiveTournament) {
            throw ValidationException::withMessages(['user' => ['O utilizador tem uma inscrição ativa num torneio; bloqueie-o em vez de o eliminar.']]);
        }
        $user->delete();
        $user->tokens()->delete();
        $this->adminLogger->log($admin, AdminAction::UserDeleted->value, 'user', $user->id, null, $request);

        return response()->noContent();
    }

    #[Authorize('restore', 'user')]
    public function restore(Request $request, User $user): JsonResponse
    {
        if (! $user->trashed()) {
            return response()->json(['data' => new AdminUserResource($user)]);
        }
        $user->restore();
        $this->adminLogger->log($request->user(), AdminAction::UserRestored->value, 'user', $user->id, null, $request);

        return response()->json(['data' => new AdminUserResource($user->fresh())]);
    }
}
