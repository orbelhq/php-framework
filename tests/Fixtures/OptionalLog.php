<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

final readonly class OptionalLog
{
    public function __construct(public ?LoggerInterface $log = null, public ?AbstractLogger $handler = null) {}
}
