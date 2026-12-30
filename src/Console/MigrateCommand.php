<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Security\ChosenSessionStore;
use Override;

/** @internal */
final readonly class MigrateCommand implements Command
{
    public function __construct(private Migrations $migrations, private ?ChosenSessionStore $sessionStore) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        $this->migrations->run(static fn(string $file) => $say("{$file} is applied."));
        $this->sessionStore?->note();
        $say('The tables are up to date.');
    }
}
