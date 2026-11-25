<?php

namespace App;

enum TransactionType: string
{
    /** Money entering the wallet, e.g. a deposit or a game prize. */
    case Deposit = 'deposit';

    /** Money leaving the wallet, e.g. a withdrawal or a ranked entry fee. */
    case Withdrawal = 'withdrawal';

    /** A compensating entry that restores a reversed debit. */
    case Reversal = 'reversal';
}
