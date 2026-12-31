<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client\Parcels;

use Throwable;

final readonly class SecondCarrier
{
    public function __construct(private ?Throwable $failure = null) {}

    public function quote(): string
    {
        return $this->failure === null ? 'second' : throw $this->failure;
    }
}
