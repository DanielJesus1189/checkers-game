<?php

namespace App\Services;

use App\Models\Tournament;
use App\Models\TournamentEvent;
use App\Models\TournamentMatch;
use App\Models\TournamentPlayer;
use App\Models\Transaction;
use App\Models\User;
use App\TournamentMatchStatus;
use App\TournamentStatus;
use App\TransactionType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class TournamentService
{
    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $admin): Tournament
    {
        $prizeScheme = $this->validatePrizeScheme((int) $data['max_players'], $data['prize_scheme']);

        return Tournament::create([
            'name' => $data['name'],
            'status' => TournamentStatus::Open,
            'entry_fee' => (int) $data['entry_fee'],
            'max_players' => (int) $data['max_players'],
            'prize_scheme' => $prizeScheme,
            'pool' => 0,
            'starts_at' => $data['starts_at'] ?? null,
            'created_by' => $admin->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Tournament $tournament, array $data): Tournament
    {
        if ($tournament->status !== TournamentStatus::Open) {
            $this->abort(422, 'Só torneios abertos podem ser atualizados.');
        }

        if (array_key_exists('max_players', $data) || array_key_exists('prize_scheme', $data)) {
            $maxPlayers = (int) ($data['max_players'] ?? $tournament->max_players);
            $prizeSchemeInput = $data['prize_scheme'] ?? $tournament->prize_scheme;
            $data['prize_scheme'] = $this->validatePrizeScheme($maxPlayers, $prizeSchemeInput);
        }

        $tournament->update([
            'name' => $data['name'] ?? $tournament->name,
            'entry_fee' => array_key_exists('entry_fee', $data) ? (int) $data['entry_fee'] : $tournament->entry_fee,
            'max_players' => array_key_exists('max_players', $data) ? (int) $data['max_players'] : $tournament->max_players,
            'prize_scheme' => $data['prize_scheme'] ?? $tournament->prize_scheme,
            'starts_at' => array_key_exists('starts_at', $data) ? $data['starts_at'] : $tournament->starts_at,
        ]);

        return $tournament->fresh();
    }

    public function register(Tournament $tournament, User $user): array
    {
        if ($user->blocked) {
            throw new AuthorizationException('Os utilizadores bloqueados não podem inscrever-se em torneios.');
        }

        if ($tournament->status !== TournamentStatus::Open) {
            $this->abort(422, 'As inscrições estão fechadas para este torneio.');
        }

        // Idempotent: if already registered, return existing
        $existing = TournamentPlayer::query()
            ->where('tournament_id', $tournament->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing !== null) {
            return [
                'tournament' => $tournament->fresh(['players.user']),
                'registered' => true,
                'already_registered' => true,
            ];
        }

        if ($tournament->entry_fee > 0 && $this->wallets->balanceFor($user) < $tournament->entry_fee) {
            throw ValidationException::withMessages([
                'balance' => 'O saldo da carteira é insuficiente para pagar a inscrição.',
            ]);
        }

        $registrationKey = (string) Str::uuid();

        return DB::transaction(function () use ($tournament, $user, $registrationKey): array {
            // Recheck under transaction
            $t = Tournament::query()->where('id', $tournament->id)->lockForUpdate()->firstOrFail();

            if ($t->status !== TournamentStatus::Open) {
                $this->abort(422, 'As inscrições estão fechadas para este torneio.');
            }

            $count = TournamentPlayer::query()->where('tournament_id', $t->id)->count();
            if ($count >= $t->max_players) {
                $this->abort(422, 'O torneio está completo.');
            }

            $already = TournamentPlayer::query()
                ->where('tournament_id', $t->id)
                ->where('user_id', $user->id)
                ->exists();
            if ($already) {
                return [
                    'tournament' => $t->fresh(['players.user']),
                    'registered' => true,
                    'already_registered' => true,
                ];
            }

            if ($t->entry_fee > 0) {
                $this->wallets->debitForTournament($user, $t->entry_fee, $t, $registrationKey);
            }

            $seed = $count + 1; // temporary seed; will be set properly on start by rank
            TournamentPlayer::create([
                'tournament_id' => $t->id,
                'user_id' => $user->id,
                'seed' => $seed,
            ]);

            $t->increment('pool', $t->entry_fee);

            return [
                'tournament' => $t->fresh(['players.user']),
                'registered' => true,
                'already_registered' => false,
            ];
        }, 3);
    }

    public function unregister(Tournament $tournament, User $user): array
    {
        if ($tournament->status !== TournamentStatus::Open) {
            $this->abort(422, 'Não é possível sair de um torneio que já começou.');
        }

        return DB::transaction(function () use ($tournament, $user): array {
            $t = Tournament::query()->where('id', $tournament->id)->lockForUpdate()->firstOrFail();

            if ($t->status !== TournamentStatus::Open) {
                $this->abort(422, 'Não é possível sair de um torneio que já começou.');
            }

            $tp = TournamentPlayer::query()
                ->where('tournament_id', $t->id)
                ->where('user_id', $user->id)
                ->first();

            if ($tp === null) {
                $this->abort(404, 'Não está inscrito neste torneio.');
            }

            $refundAmount = $this->refundEntry($t, $user);

            $tp->delete();
            $t->decrement('pool', $refundAmount);

            return [
                'tournament' => $t->fresh(['players.user']),
                'unregistered' => true,
            ];
        }, 3);
    }

    public function start(Tournament $tournament, User $admin): Tournament
    {
        return DB::transaction(function () use ($tournament): Tournament {
            $t = Tournament::query()->where('id', $tournament->id)->lockForUpdate()->firstOrFail();

            if ($t->status !== TournamentStatus::Open) {
                $this->abort(422, 'Só torneios abertos podem ser iniciados.');
            }

            $players = TournamentPlayer::query()
                ->where('tournament_id', $t->id)
                ->with('user')
                ->get();

            if ($players->count() !== $t->max_players) {
                $this->abort(422, 'O torneio não está completo.');
            }

            // Seed by rank desc, then user id asc for tie-break
            $sorted = $players->sortBy([
                ['user.rank', 'desc'],
                ['user.id', 'asc'],
            ])->values();

            foreach ($sorted as $index => $tp) {
                $tp->update(['seed' => $index + 1]);
            }

            // Build bracket
            $this->buildBracket($t, $sorted->pluck('user')->all());

            $t->update([
                'status' => TournamentStatus::InProgress,
            ]);

            $this->recordEvent($t, 'started');

            return $t->fresh(['players.user', 'matches']);
        }, 3);
    }

    public function cancel(Tournament $tournament): Tournament
    {
        return DB::transaction(function () use ($tournament): Tournament {
            $t = Tournament::query()->where('id', $tournament->id)->lockForUpdate()->firstOrFail();

            if ($t->status !== TournamentStatus::Open) {
                $this->abort(422, 'Só torneios abertos podem ser cancelados.');
            }

            $players = TournamentPlayer::query()
                ->where('tournament_id', $t->id)
                ->with('user')
                ->get();

            foreach ($players as $tp) {
                $this->refundEntry($t, $tp->user);
            }

            $t->update([
                'status' => TournamentStatus::Cancelled,
                'pool' => 0,
            ]);

            $this->recordEvent($t, 'cancelled');

            return $t->fresh();
        }, 3);
    }

    /**
     * Gravar um evento leve na mesma transação da mudança de estado.
     * O WebSocket mantém o cursor (`after_id`) e não precisa de apagar eventos antigos.
     */
    private function recordEvent(Tournament $tournament, string $type): TournamentEvent
    {
        return TournamentEvent::create([
            'tournament_id' => $tournament->id,
            'type' => $type,
            'payload' => [
                'tournament_id' => $tournament->id,
                'name' => $tournament->name,
                'status' => $tournament->status->value,
                'timestamp' => now()->toIso8601String(),
            ],
            'created_at' => now(),
        ]);
    }

    private function refundEntry(Tournament $tournament, User $user): int
    {
        $entry = Transaction::query()
            ->where('user_id', $user->id)
            ->where('tournament_id', $tournament->id)
            ->where('type', TransactionType::TournamentEntry)
            ->where('status', 'completed')
            ->orderByDesc('id')
            ->first();

        if ($entry === null) {
            return 0;
        }

        $alreadyRefunded = Transaction::query()
            ->where('user_id', $user->id)
            ->where('tournament_id', $tournament->id)
            ->where('type', TransactionType::TournamentRefund)
            ->where('id', '>', $entry->id)
            ->exists();

        if ($alreadyRefunded) {
            throw new InvalidArgumentException('A transação desta inscrição já foi reembolsada.');
        }

        $refundAmount = abs((int) $entry->amount);
        if ($refundAmount > 0) {
            $this->wallets->creditForTournament(
                $user,
                $refundAmount,
                TransactionType::TournamentRefund,
                $tournament,
                'tournament-refund-entry-'.$entry->id,
            );
        }

        return $refundAmount;
    }

    /**
     * @param  array<int, User>  $players  sorted by seed 1..n (best first)
     */
    private function buildBracket(Tournament $tournament, array $players): void
    {
        $n = count($players);
        // Standard seeding pairs: for bracket of n, pair seed1 vs seedN, seed2 vs seedN-1 etc for first round
        $rounds = (int) log($n, 2); // 2->1,4->2,8->3,16->4
        $matchesByRound = [];

        // Create all matches for all rounds (empty initially)
        for ($r = 1; $r <= $rounds; $r++) {
            $matchesInRound = $n / (2 ** $r);
            for ($pos = 1; $pos <= $matchesInRound; $pos++) {
                $matchesByRound[$r][$pos] = TournamentMatch::create([
                    'tournament_id' => $tournament->id,
                    'round' => $r,
                    'position' => $pos,
                    'status' => TournamentMatchStatus::Pending,
                ]);
            }
        }

        // Wire next_match_id
        for ($r = 1; $r < $rounds; $r++) {
            foreach ($matchesByRound[$r] as $pos => $match) {
                $nextPos = (int) ceil($pos / 2);
                $slot = ($pos % 2 === 1) ? 'player1' : 'player2';
                $match->update([
                    'next_match_id' => $matchesByRound[$r + 1][$nextPos]->id,
                    'next_match_slot' => $slot,
                ]);
            }
        }

        // Set first round players with standard seeding
        $firstRoundMatches = $matchesByRound[1];
        $matchCount = count($firstRoundMatches);
        for ($i = 0; $i < $matchCount; $i++) {
            $p1 = $players[$i] ?? null;
            $p2 = $players[$n - 1 - $i] ?? null;
            $match = $firstRoundMatches[$i + 1];
            $match->update([
                'player1_id' => $p1?->id,
                'player2_id' => $p2?->id,
                'status' => ($p1 && $p2) ? TournamentMatchStatus::Ready : TournamentMatchStatus::Pending,
            ]);
        }
    }

    /**
     * @return array<float, float>
     */
    private function validatePrizeScheme(int $maxPlayers, mixed $scheme): array
    {
        if (! is_array($scheme)) {
            throw ValidationException::withMessages(['prize_scheme' => 'O esquema de prémios tem de ser um objeto.']);
        }

        $sum = 0.0;
        foreach ($scheme as $key => $value) {
            if (! is_numeric($value) || $value < 0) {
                throw ValidationException::withMessages(['prize_scheme' => 'As percentagens dos prémios têm de ser números não negativos.']);
            }
            $sum += (float) $value;
        }

        if (abs($sum - 100.0) > 0.01) {
            throw ValidationException::withMessages(['prize_scheme' => 'As percentagens do esquema de prémios têm de somar 100.']);
        }

        return $scheme;
    }

    private function abort(int $status, string $message): never
    {
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => (object) [],
        ], $status));
    }
}
