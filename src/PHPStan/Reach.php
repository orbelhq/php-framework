<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

/**
 * What some code may do with the tables.
 */
enum Reach: string
{
    /** No rule holds it, such as a test. */
    case Unheld = 'unheld';

    /** It never sees them. */
    case Closed = 'closed';

    /** It gives the database to what opens them, and does nothing else with it. */
    case Hands = 'hands';

    /** It opens them: a service, which every other code calls. */
    case Opens = 'opens';

    /** It opens them for the service alone: what uses it reaches them too. */
    case Free = 'free';
}
