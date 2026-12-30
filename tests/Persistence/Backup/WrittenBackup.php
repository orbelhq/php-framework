<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use Closure;
use Orbel\Persistence\Backup\Backup;
use Override;

/** A copy that is written at once, and that the test decides how to check. */
final readonly class WrittenBackup implements Backup
{
    /** @param Closure(string): mixed $check */
    public function __construct(private Closure $check) {}

    #[Override]
    public function extension(): string
    {
        return 'db';
    }

    #[Override]
    public function save(string $copy): void
    {
        touch($copy);
    }

    #[Override]
    public function check(string $copy): void
    {
        ($this->check)($copy);
    }

    #[Override]
    public function restore(string $copy): void {}
}
