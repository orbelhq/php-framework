<?php

declare(strict_types=1);

namespace Market\Subscribers\Application;

use Orbel\Application\View;

final readonly class SecretView extends View
{
    public function __construct(public string $secret) {}
}
