<?php

declare(strict_types=1);

namespace Unbuilt\Labels\Domain\Events;

final readonly class LabelAsked
{
    public function __construct(public string $text) {}
}
