<?php

namespace App\Models;

use Database\Factories\GameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'uuid',
    'player1_id',
    'player2_id',
    'winner_id',
    'type',
    'status',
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
            'began_at' => 'datetime',
            'ended_at' => 'datetime',
            'total_time' => 'float',
            'moves' => 'array',
            'is_public' => 'boolean',
            'entry_fee' => 'integer',
            'prize' => 'integer',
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
}
