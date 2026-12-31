<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use DateTimeImmutable;
use Orbel\Application\View;

/**
 * The secret is only shown here: the core keeps it encrypted (J63).
 *
 * @internal
 */
final readonly class NewSigningKey extends View
{
    public function __construct(
        public ApiKeyId $id,
        public string $signingSecret,
        public string $name,
        public DateTimeImmutable $expiresAt,
    ) {}
}
