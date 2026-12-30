<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;
use Orbel\Application\View;

/** The token is only shown here: the core keeps its hash. */
final readonly class NewSession extends View
{
    /** @internal */
    public const string LOCATION = '/v1/sessions/current';

    /** @internal */
    public function __construct(public string $token, public DateTimeImmutable $expiresAt) {}
}
