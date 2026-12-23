<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;

/**
 * What a logger receives above the level of the line that each request writes.
 */
final class CollectingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $lines = [];

    /** @var list<array<mixed>> */
    public array $contexts = [];

    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if ($level === LogLevel::DEBUG) {
            return;
        }

        $this->lines[] = (is_string($level) ? $level : '?') . ' ' . $message;
        $this->contexts[] = $context;
    }
}
