<?php

declare(strict_types=1);

namespace Relay\Calls\Application;

use Orbel\Application\View;

final readonly class ServiceAnswerView extends View
{
    public function __construct(public int $status, public string $body) {}
}
