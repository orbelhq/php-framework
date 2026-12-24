<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\Application;
use Orbel\Foundation\Wiring;
use Override;

/**
 * `orbel cache prune`: deletes what has expired, the entries of the cache and, in the database, the sessions, the
 * counts and the idempotency keys. A worker does it by itself; run it from cron under PHP-FPM.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class CachePruneCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'cache prune';
    }

    #[Override]
    public function description(): string
    {
        return 'Delete the expired entries, sessions, counts and keys, for cron under PHP-FPM';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $pruned = new Wiring(Application::open($this->basePath))->pruner()->prune();
        $text = $pruned ? 'Expired entries deleted.' : 'Some entries of the cache could not be read or deleted.';
        $output->result($arguments, ['pruned' => $pruned], $text);

        return $pruned ? 0 : 1;
    }
}
