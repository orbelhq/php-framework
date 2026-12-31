<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use DateTimeImmutable;
use Orbel\Validation\Length;

/** @internal */
final class CreateApiKeyInput
{
    #[Length(1, 100)]
    public string $name;

    public ?DateTimeImmutable $expiresAt = null;

    public bool $mustSign = false;

    public string $authorization;
}
