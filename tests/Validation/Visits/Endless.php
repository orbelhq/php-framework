<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\ValueObject;

final readonly class Endless extends ValueObject
{
    public function __construct(public ?self $value = null) {}
}
