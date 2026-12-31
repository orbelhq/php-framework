<?php

declare(strict_types=1);

namespace Relay\Deliveries\Infrastructure;

final readonly class LabelResponse
{
    public function __construct(public string $text) {}
}
