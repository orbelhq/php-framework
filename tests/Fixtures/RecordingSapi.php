<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\Sapi;
use Override;

/**
 * Records the headers instead of sending them: under the CLI, PHP sends none.
 */
final class RecordingSapi implements Sapi
{
    /** @var list<array{string, bool, int}> each header sent: line, replace and status code */
    public array $headers = [];

    /** @var list<string> each header removed */
    public array $removed = [];

    #[Override]
    public function removeHeader(string $name): void
    {
        $this->removed[] = $name;
    }

    #[Override]
    public function header(string $line, bool $replace = true, int $status = 0): void
    {
        $this->headers[] = [$line, $replace, $status];
    }
}
