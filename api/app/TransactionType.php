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

    /** Ranked entry debited when a game starts. */
    case GameEntry = 'game_entry';

    /** Ranked prize credited to the winner. */
    case GamePrize = 'game_prize';

    /** Ranked entry returned after a draw or cancellation. */
    case GameRefund = 'game_refund';

    /** Tournament entry fee debited at registration. */
    case TournamentEntry = 'tournament_entry';

    /** Tournament entry fee refunded before the tournament starts. */
    case TournamentRefund = 'tournament_refund';

    /** Tournament stage prize credited to a player. */
    case TournamentPrize = 'tournament_prize';
}
