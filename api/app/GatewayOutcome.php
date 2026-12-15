<?php

namespace App;

enum GatewayOutcome: string
{
    /** The gateway returned 201 and the ledger entry may be finalised. */
    case Success = 'success';

    /** The gateway returned 422 with reusable validation errors. */
    case Invalid = 'invalid';

    /** The gateway returned a response that confirms the operation was rejected. */
    case Unavailable = 'unavailable';

    /** The response could follow a completed operation; keep pending for reconciliation. */
    case Ambiguous = 'ambiguous';
}
