<?php

namespace App;

enum TransactionStatus: string
{
    /** Written before the external call; the outcome is not known yet. */
    case Pending = 'pending';

    /** The gateway confirmed the operation and the ledger effect is final. */
    case Completed = 'completed';

    /** The gateway rejected the operation or it was reversed. */
    case Failed = 'failed';
}
