<?php

declare(strict_types=1);

namespace Florist\Orders\Application;

use Orbel\Application\View;

final readonly class Recipient extends View
{
    public function __construct(public ?string $phone) {}
}
