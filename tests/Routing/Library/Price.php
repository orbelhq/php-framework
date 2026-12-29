<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Domain\ValueObject;

final readonly class Price extends ValueObject
{
    public string $label;

    public function __construct(public int $amount, public string $currency)
    {
        $this->label = "{$amount} {$currency}";
    }
}
