<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\Cache\DatabaseStore;
use Orbel\Http\Server\SqlIdempotency;
use Orbel\Jobs\Cleaning;
use Orbel\Lock\SqlLocks;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Persistence\OldRows;
use Orbel\Security\SessionRevocations;
use Orbel\Security\SqlCounter;
use Orbel\Security\SqlSessions;
use Orbel\Webhooks\ReceivedWebhooks;

/**
 * Cleans the tables of the core that the project activated, and no other one (P21).
 *
 * @internal
 */
final readonly class ProjectCleaning
{
    public function __construct(private ProjectNeeds $needs, private ProjectDatabases $databases) {}

    public function cleaning(): Cleaning
    {
        $oldRows = array_map(static fn(TableModel $table): ?OldRows => match ($table) {
            TableModel::RateLimits => SqlCounter::oldRows(),
            TableModel::Locks => SqlLocks::oldRows(),
            TableModel::IdempotencyKeys => SqlIdempotency::oldRows(),
            TableModel::ReceivedWebhooks => ReceivedWebhooks::oldRows(),
            TableModel::Cache => DatabaseStore::oldRows(),
            TableModel::UserSessions => SqlSessions::oldRows(),
            TableModel::SessionRevocations => SessionRevocations::oldRows(),
            TableModel::TransactionLocks,
            TableModel::ScheduledTasks,
            TableModel::FeatureFlags,
            TableModel::BackgroundJobs,
            TableModel::SessionStore => null,
        }, $this->needs->tables());

        return new Cleaning(
            $this->databases->reads,
            $this->databases->main->engine,
            $this->databases->transaction,
            array_values(array_filter($oldRows)),
        );
    }
}
