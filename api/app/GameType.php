<?php

namespace App;

enum GameType: string
{
    case Casual = 'C';
    case Ranked = 'R';
    case Bot = 'B';
    case Tournament = 'T';

    /**
     * Only ranked and tournament games change the players' rank.
     */
    public function affectsRank(): bool
    {
        return match ($this) {
            self::Ranked, self::Tournament => true,
            self::Casual, self::Bot => false,
        };
    }

    /**
     * In Phase 3 only ranked games move money.
     */
    public function affectsMoney(): bool
    {
        return $this === self::Ranked;
    }

    /**
     * Games without money or rank can be private; the remaining types are public.
     */
    public function isPublicByDefault(): bool
    {
        return match ($this) {
            self::Casual, self::Bot => false,
            self::Ranked, self::Tournament => true,
        };
    }
}
