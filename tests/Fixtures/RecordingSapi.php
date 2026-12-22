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
    /** @var list<string> each line sent, the status line last */
    public array $headers = [];

    public int $status = 0;

    public bool $defaultType = true;

    /** @var list<string> each header removed */
    public array $removed = [];

    #[Override]
    public function removeHeader(string $name): void
    {
        $this->removed[] = $name;
    }

    #[Override]
    public function started(): bool
    {
        return $this->status !== 0;
    }

    #[Override]
    public function noDefaultType(): void
    {
        $this->defaultType = false;
    }

    #[Override]
    public function status(string $line, int $code): void
    {
        $this->headers[] = $line;
        $this->status = $code;
    }

    #[Override]
    public function header(string $line): void
    {
        $this->headers[] = $line;
    }
}
