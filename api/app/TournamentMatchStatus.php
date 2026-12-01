<?php

namespace App;

enum TournamentMatchStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case InProgress = 'in_progress';
    case Finished = 'finished';
}
