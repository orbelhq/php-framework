<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

/**
 * Whether a user can add its first second proof (J43).
 *
 * @internal
 */
enum EnrollmentAccess
{
    case Allowed;

    case WithCode;

    case Refused;
}
