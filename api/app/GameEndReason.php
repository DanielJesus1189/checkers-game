<?php

namespace App;

enum GameEndReason: string
{
    case Captured = 'captured';
    case Blocked = 'blocked';
    case Resigned = 'resigned';
    case Timeout = 'timeout';
    case Abandoned = 'abandoned';
    case DrawAgreed = 'draw_agreed';
    case DrawRepetition = 'draw_repetition';
    case Draw20Moves = 'draw_20_moves';
    case Draw12MoveRule = 'draw_12_move_rule';

    public function isDraw(): bool
    {
        return match ($this) {
            self::DrawAgreed, self::DrawRepetition, self::Draw20Moves, self::Draw12MoveRule => true,
            default => false,
        };
    }
}
