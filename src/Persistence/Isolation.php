<?php

declare(strict_types=1);

namespace Orbel\Persistence;

enum Isolation
{
    /** Each statement sees what is stored when it starts. */
    case ReadCommitted;

    /** As if the actions were done one after the other. */
    case Serializable;

    /** Every statement of a read sees the same moment. */
    case RepeatableRead;
}
