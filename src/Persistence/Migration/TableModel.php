<?php

declare(strict_types=1);

namespace Orbel\Persistence\Migration;

/**
 * The stub that creates a table of the core. `orbel` copies it into the `migrations/` of a project, and only a test
 * runs it from `stubs/`.
 *
 * @internal
 */
enum TableModel: string
{
    case TransactionLocks = 'create_transaction_locks.sql';

    case RateLimits = 'create_rate_limits.sql';

    case Locks = 'create_locks.sql';

    case ScheduledTasks = 'create_scheduled_tasks.sql';

    case IdempotencyKeys = 'create_idempotency_keys.sql';

    case Cache = 'create_cache.sql';

    case FeatureFlags = 'create_feature_flags.sql';

    case BackgroundJobs = 'create_background_jobs.sql';

    case UserSessions = 'create_user_sessions.sql';

    case SessionRevocations = 'create_session_revocations.sql';

    case SessionStore = 'create_session_store.sql';

    public function file(): string
    {
        return __DIR__ . "/stubs/{$this->value}";
    }

    /** @return string what a developer reads when the project does not hold it */
    public function advice(): string
    {
        [$use, $command] = match ($this) {
            self::TransactionLocks => ['can lock a name during a transaction', 'orbel update'],
            self::RateLimits => ['counts the requests of its callers', 'orbel update'],
            self::Locks => ['can use Lock', 'orbel update'],
            self::ScheduledTasks => ['can work at fixed times', 'orbel update'],
            self::IdempotencyKeys => ['keeps the Idempotency-Key of its callers', 'orbel add idempotency'],
            self::Cache => ['keeps its cache in the database', 'orbel add cache'],
            self::FeatureFlags => ['has a route with ->feature(…)', 'orbel add feature-flags'],
            self::BackgroundJobs => ['works in the background', 'orbel add jobs'],
            self::UserSessions,
            self::SessionRevocations,
            self::SessionStore => ['opens sessions', 'orbel add auth'],
        };

        return "This project {$use}, and its table is not in migrations/. Run: {$command} (K18)";
    }
}
