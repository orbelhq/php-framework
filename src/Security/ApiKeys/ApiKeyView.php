<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use DateTimeImmutable;
use Orbel\Application\View;

/** @internal */
final readonly class ApiKeyView extends View
{
    public function __construct(
        public ApiKeyId $id,
        public string $name,
        public DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $lastUsedAt,
    ) {}
}
