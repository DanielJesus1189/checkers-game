<?php

namespace App\Exceptions;

use App\Models\User;
use RuntimeException;

final class InsufficientGameBalanceException extends RuntimeException
{
    public function __construct(public readonly User $user)
    {
        parent::__construct(sprintf(
            'Player %s does not have enough balance to start a ranked game.',
            $user->nickname,
        ));
    }
}
