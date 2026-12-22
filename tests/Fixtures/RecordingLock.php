<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Closure;
use Orbel\Cache\Lock;
use Override;

/**
 * A lock in memory that records each name it is asked for.
 */
final class RecordingLock implements Lock
{
    /** @var list<string> */
    public array $names = [];

    #[Override]
    public function hold(string $name, Closure $work): mixed
    {
        $this->names[] = $name;

        return $work();
    }
}
