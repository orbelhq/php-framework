<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use Orbel\Jobs\Queue\QueueCheck;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Persistence\Migration\Renewal;
use Orbel\Security\Session\ChosenSessionStore;
use Override;

/** @internal */
final readonly class MigrateCommand implements Command
{
    /**
     * @param list<Renewal> $renewals
     * @param ?Approval $approval null on the machine of a developer
     */
    public function __construct(
        private QueueCheck $queue,
        private Migrations $migrations,
        private ?ChosenSessionStore $sessionStore,
        private array $renewals,
        private ?Approval $approval,
    ) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        $this->approval?->refuseUnapproved();
        $this->queue->refuseLostJob();
        $this->migrations->run(static fn(string $file) => $say("{$file} is applied."));
        $this->sessionStore?->note();

        foreach ($this->renewals as $renewal) {
            $renewal->run();
        }

        $say('The tables are up to date.');
    }
}
