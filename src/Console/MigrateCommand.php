<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use Orbel\Persistence\Migration\Migrations;
use Override;

/** @internal */
final readonly class MigrateCommand implements Command
{
    public function __construct(private Migrations $migrations) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        $this->migrations->run(static fn(string $file) => $say("{$file} is applied."));
        $say('The tables are up to date.');
    }
}
