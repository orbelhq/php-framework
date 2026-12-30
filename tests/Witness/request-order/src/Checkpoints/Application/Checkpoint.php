<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\Application;

use Orbel\Observability\Log;

final class Checkpoint
{
    /** @param array<string, string> $fields */
    public static function pass(string $name, array $fields = []): void
    {
        Log::info('checkpoint.passed', 'Checkpoint passed', ['checkpoint' => $name, ...$fields]);
    }
}
