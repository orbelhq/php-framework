<?php

declare(strict_types=1);

namespace Orbel\Persistence;

/** @internal */
enum Failure
{
    case Duplicate;

    /** Two transactions waited for each other: this one was cancelled, and can start again. */
    case Deadlock;

    case LockTimeout;

    case ConnectionLost;

    /** The connection was lost before the answer to COMMIT: nobody knows whether everything is stored. */
    case CommitUnknown;

    case WrongValue;

    case MissingTable;

    case Other;
}
