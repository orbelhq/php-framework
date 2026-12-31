<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;
use Orbel\Application\View;

/** The first proof is right, and no session is open yet: the user gives the second one. */
final readonly class NextStep extends View
{
    /** @internal */
    public const string TOTP = 'totp';

    /** @internal */
    public const string ENROLLMENT = 'totp_enrollment';

    /** @internal */
    public function __construct(
        public string $step,
        public string $mfaToken,
        public DateTimeImmutable $expiresAt,
        public bool $needsEnrollmentCode,
    ) {}
}
