<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use Orbel\ApiKeys\ApiKeyCallers;
use Orbel\ApiKeys\SignedRequests;
use Orbel\Cache\DatabaseStore;
use Orbel\Files\LostFiles;
use Orbel\Http\Server\SqlIdempotency;
use Orbel\Jobs\Cleaning;
use Orbel\Lock\SqlLocks;
use Orbel\Notifications\PushDevices;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Removable;
use Orbel\Security\PendingSignIns;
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
    public function __construct(
        private ProjectNeeds $needs,
        private ProjectDatabases $databases,
        private ProjectStores $stores,
    ) {}

    public function cleaning(): Cleaning
    {
        $oldRows = array_map($this->leftIn(...), $this->needs->tablesOfTheCore());

        return new Cleaning(
            $this->databases->reads,
            $this->databases->main->engine,
            $this->databases->transaction,
            [...array_values(array_filter($oldRows)), ...$this->needs->packages->oldRows()],
        );
    }

    /** @return ?Removable null when nothing grows old in this table */
    private function leftIn(TableModel $table): ?Removable
    {
        return match ($table) {
            TableModel::RateLimits => SqlCounter::oldRows(),
            TableModel::Locks => SqlLocks::oldRows(),
            TableModel::IdempotencyKeys => SqlIdempotency::oldRows(),
            TableModel::ReceivedWebhooks => ReceivedWebhooks::oldRows(),
            TableModel::StoredFiles => new LostFiles($this->stores->files),
            TableModel::Cache => DatabaseStore::oldRows(),
            TableModel::PushDevices => PushDevices::oldRows(),
            TableModel::UserSessions,
            TableModel::SessionRevocations,
            TableModel::PendingSignIns,
            TableModel::ApiKeys,
            TableModel::SignatureNonces => self::oldRowsOfTheCallers($table),
            TableModel::TransactionLocks,
            TableModel::ScheduledTasks,
            TableModel::FeatureFlags,
            TableModel::BackgroundJobs,
            TableModel::SessionStore,
            TableModel::MfaEnrollments => null,
        };
    }

    /**
     * @param TableModel::UserSessions|TableModel::SessionRevocations
     *     |TableModel::PendingSignIns|TableModel::ApiKeys|TableModel::SignatureNonces $table
     */
    private static function oldRowsOfTheCallers(TableModel $table): OldRows
    {
        return match ($table) {
            TableModel::UserSessions => SqlSessions::oldRows(),
            TableModel::SessionRevocations => SessionRevocations::oldRows(),
            TableModel::PendingSignIns => PendingSignIns::oldRows(),
            TableModel::ApiKeys => ApiKeyCallers::oldRows(),
            TableModel::SignatureNonces => SignedRequests::oldRows(),
        };
    }
}
