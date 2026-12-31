<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Bakery;

use Orbel\Notifications\Message;
use Override;

final readonly class Letter implements Message
{
    public function __construct(#[Override] public ?string $to) {}
}
