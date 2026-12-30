<?php

declare(strict_types=1);

namespace Accounts\Notes\Domain;

use Orbel\Domain\ValueObject;

final readonly class Author extends ValueObject
{
    public function __construct(public string $name, public string $place) {}
}
