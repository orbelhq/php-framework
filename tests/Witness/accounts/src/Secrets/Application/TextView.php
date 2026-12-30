<?php

declare(strict_types=1);

namespace Accounts\Secrets\Application;

use Orbel\Application\View;

final readonly class TextView extends View
{
    public function __construct(public string $text) {}
}
