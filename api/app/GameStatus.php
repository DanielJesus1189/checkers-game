<?php

namespace App;

enum GameStatus: string
{
    case Pending = 'PE';
    case Playing = 'PL';
    case Ended = 'E';
    case Interrupted = 'I';

    public function isFinished(): bool
    {
        return $this === self::Ended;
    }

    public function isCancellable(): bool
    {
        return in_array($this, [self::Pending, self::Playing], true);
    }
}
