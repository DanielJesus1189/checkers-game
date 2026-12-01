<?php

namespace App;

enum TournamentStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Finished = 'finished';
    case Cancelled = 'cancelled';

    public function isJoinable(): bool
    {
        return $this === self::Open;
    }
}
