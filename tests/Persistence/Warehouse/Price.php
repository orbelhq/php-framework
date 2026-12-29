<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\ValueObject;

final readonly class Price extends ValueObject
{
    public function __construct(public int $amount, public Label $currency) {}
}
