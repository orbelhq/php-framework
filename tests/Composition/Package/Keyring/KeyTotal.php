<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Domain\ValueObject;

final readonly class KeyTotal extends ValueObject
{
    public function __construct(public int $value) {}
}
