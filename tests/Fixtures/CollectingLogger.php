<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

final class CollectingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $lines = [];

    /** @var list<array<mixed>> */
    public array $contexts = [];

    #[Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->lines[] = (is_string($level) ? $level : '?') . ' ' . $message;
        $this->contexts[] = $context;
    }
}
