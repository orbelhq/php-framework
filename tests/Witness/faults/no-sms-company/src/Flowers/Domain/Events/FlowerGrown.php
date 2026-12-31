<?php

declare(strict_types=1);

namespace NoSmsCompany\Flowers\Domain\Events;

final readonly class FlowerGrown
{
    public function __construct(public string $phone) {}
}
