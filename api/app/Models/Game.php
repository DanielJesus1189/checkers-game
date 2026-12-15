<?php

namespace App\Models;

use App\GameEndReason;
use App\GameStatus;
use App\GameType;
use Database\Factories\GameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'uuid',
    'player1_id',
    'player2_id',
    'winner_id',
    'type',
    'status',
    'bot_level',
    'began_at',
    'ended_at',
    'total_time',
    'player1_moves',
    'player2_moves',
    'end_reason',
    'entry_fee',
    'prize',
    'player1_rank_before',
    'player1_rank_after',
    'player2_rank_before',
    'player2_rank_after',
    'moves',
    'is_public',
    'tournament_match_id',
])]
class Game extends Model
{
    /** @use HasFactory<GameFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => GameType::class,
            'status' => GameStatus::class,
            'end_reason' => GameEndReason::class,
            'began_at' => 'datetime',
            'ended_at' => 'datetime',
            'total_time' => 'float',
            'player1_moves' => 'integer',
            'player2_moves' => 'integer',
            'entry_fee' => 'integer',
            'prize' => 'integer',
            'player1_rank_before' => 'integer',
            'player1_rank_after' => 'integer',
            'player2_rank_before' => 'integer',
            'player2_rank_after' => 'integer',
            'moves' => 'array',
            'is_public' => 'boolean',
        ];
    }

    public function player1(): BelongsTo
    {
        return $this->belongsTo(User::class, 'player1_id');
    }

    public function player2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'player2_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winner_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function tournamentMatch(): BelongsTo
    {
        return $this->belongsTo(TournamentMatch::class);
    }

    /**
     * @param  Builder<Game>  $query
     */
    public function scopeFinished(Builder $query): void
    {
        $query->where('status', GameStatus::Ended);
    }

    /**
     * @param  Builder<Game>  $query
     */
    public function scopePublic(Builder $query): void
    {
        $query->where('is_public', true);
    }

    /**
     * @param  Builder<Game>  $query
     */
    public function scopeRanked(Builder $query): void
    {
        $query->where('type', GameType::Ranked);
    }

    /**
     * @param  Builder<Game>  $query
     */
    public function scopeVisibleInPublicList(Builder $query): void
    {
        $query->finished()
            ->public()
            ->whereIn('type', array_map(
                fn (GameType $type): string => $type->value,
                [GameType::Casual, GameType::Ranked, GameType::Tournament],
            ));
    }

    /**
     * @param  Builder<Game>  $query
     */
    public function scopeOfUser(Builder $query, User $user): void
    {
        $query->where(function (Builder $inner) use ($user): void {
            $inner->where('player1_id', $user->id)
                ->orWhere('player2_id', $user->id);
        });
    }

    public function involves(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return in_array($user->id, array_filter([$this->player1_id, $this->player2_id]), true);
    }

    public function isDraw(): bool
    {
        if ($this->status !== GameStatus::Ended || $this->winner_id !== null) {
            return false;
        }

        if ($this->type === GameType::Bot) {
            return $this->end_reason?->isDraw() ?? false;
        }

        return true;
    }
}
