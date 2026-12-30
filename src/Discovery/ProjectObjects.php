<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Closure;
use Orbel\Application\UnitOfWork;
use Orbel\Config\CoreSettings;
use Orbel\Config\Settings;
use Orbel\Jobs\EventMetrics;
use Orbel\Jobs\SqlOutbox;
use Orbel\Observability\PsrLogger;
use Orbel\Persistence\Database;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Reads;
use Orbel\Persistence\SqlUnitOfWork;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * What the core gives to the constructors of a project.
 *
 * @internal
 */
final readonly class ProjectObjects
{
    public function __construct(
        private CoreSettings $settings,
        private ProjectFolder $project,
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ProjectStores $stores,
        private ProjectSessions $sessions,
        private Substitutes $substitutes,
    ) {}

    /** @return array<class-string, object> */
    public function by(Mappings $mappings): array
    {
        $reads = new Reads($this->databases->reads, $this->databases->main->engine, $mappings);
        $metrics = new EventMetrics($this->databases->metrics);
        $outbox = new SqlOutbox($this->databases->transaction, $this->needs->listeners, $metrics);

        return [
            Database::class => new Database($this->databases->transaction, $mappings, $outbox),
            Reads::class => $reads,
            UnitOfWork::class => new SqlUnitOfWork($this->databases->transaction),
            Settings::class => $this->settings->ofTheProject,
            ClockInterface::class => $this->substitutes->clock,
            LoggerInterface::class => new PsrLogger(),
            ...$this->sessions->factory->coreActions($reads),
            ...$this->substitutes->objects,
        ];
    }

    /**
     * @param Closure(class-string): object $build gives the store that a project writes
     * @return array<class-string, object>
     */
    public function ofTheCache(Closure $build): array
    {
        return new ProjectCache(
            $this->settings->stores,
            $this->project,
            $this->databases,
            $this->stores,
            $this->substitutes,
        )->objects($build);
    }
}
