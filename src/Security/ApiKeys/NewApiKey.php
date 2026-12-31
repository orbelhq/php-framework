<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use DateTimeImmutable;
use Orbel\Application\View;

/**
 * The key is only shown here: the core keeps its hash.
 *
 * @internal
 */
final readonly class NewApiKey extends View
{
    public function __construct(
        public ApiKeyId $id,
        public string $key,
        public string $name,
        public DateTimeImmutable $expiresAt,
    ) {}
}
