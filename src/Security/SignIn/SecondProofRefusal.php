<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

/** @internal */
enum SecondProofRefusal: string
{
    case SignInExpired = 'sign_in_expired';

    case WrongCode = 'wrong_code';

    case EnrollmentRefused = 'mfa_enrollment_refused';

    case WrongEnrollmentCode = 'wrong_enrollment_code';

    public function error(): SecondProofRefused
    {
        return new SecondProofRefused($this, match ($this) {
            self::SignInExpired => 'This sign in is over. Sign in again.',
            self::WrongCode => 'This code is not right.',
            self::EnrollmentRefused => 'This sign in is not enough to add a second proof. Ask the team for a code.',
            self::WrongEnrollmentCode => 'Send enrollmentCode, the code that the team gave you.',
        });
    }
}
