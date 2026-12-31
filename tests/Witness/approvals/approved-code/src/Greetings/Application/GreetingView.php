<?php

declare(strict_types=1);

namespace Welcome\Greetings\Application;

use Orbel\Application\View;

final readonly class GreetingView extends View
{
    public function __construct(public string $text) {}
}
