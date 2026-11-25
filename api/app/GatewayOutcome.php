<?php

namespace App;

enum GatewayOutcome: string
{
    /** The gateway returned 201 and the ledger entry may be finalised. */
    case Success = 'success';

    /** The gateway returned 422 with reusable validation errors. */
    case Invalid = 'invalid';

    /** The gateway returned a non-201, non-422 response (typically 5xx). */
    case Unavailable = 'unavailable';

    /** The gateway did not answer; the transaction stays pending for reconciliation. */
    case Ambiguous = 'ambiguous';
}
