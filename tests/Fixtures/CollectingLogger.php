<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Psr\Log\AbstractLogger;
use Stringable;

final class CollectingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $lines = [];

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->lines[] = (is_string($level) ? $level : '?') . ' ' . $message;
    }
}
