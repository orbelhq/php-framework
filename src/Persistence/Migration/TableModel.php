<?php

declare(strict_types=1);

namespace Orbel\Persistence\Migration;

use Override;

/**
 * The stub that creates a table of the core. `orbel` copies it into the `migrations/` of a project, and only a test
 * runs it from `stubs/`.
 *
 * @internal
 */
enum TableModel: string implements RequiredTable
{
    case TransactionLocks = 'create_transaction_locks.sql';

    case RateLimits = 'create_rate_limits.sql';

    case Locks = 'create_locks.sql';

    case ScheduledTasks = 'create_scheduled_tasks.sql';

    case IdempotencyKeys = 'create_idempotency_keys.sql';

    case ReceivedWebhooks = 'create_received_webhooks.sql';

    case ApiKeys = 'create_api_keys.sql';

    case SignatureNonces = 'create_signature_nonces.sql';

    case StoredFiles = 'create_stored_files.sql';

    case PushDevices = 'create_push_devices.sql';

    case Cache = 'create_cache.sql';

    case FeatureFlags = 'create_feature_flags.sql';

    case BackgroundJobs = 'create_background_jobs.sql';

    case UserSessions = 'create_user_sessions.sql';

    case SessionRevocations = 'create_session_revocations.sql';

    case SessionStore = 'create_session_store.sql';

    case PendingSignIns = 'create_pending_sign_ins.sql';

    case MfaEnrollments = 'create_mfa_enrollments.sql';

    /** The same files as in `stubs/every-project/`, that `orbel update` copies. */
    public const array OF_EVERY_PROJECT = [
        self::TransactionLocks,
        self::RateLimits,
        self::Locks,
        self::ScheduledTasks,
    ];

    /** Why a project has each table. */
    private const array USES = [
        self::TransactionLocks->value => 'can lock a name during a transaction',
        self::RateLimits->value => 'counts the requests of its callers',
        self::Locks->value => 'can use Lock',
        self::ScheduledTasks->value => 'can work at fixed times',
        self::IdempotencyKeys->value => 'keeps the Idempotency-Key of its callers',
        self::ReceivedWebhooks->value => 'receives webhooks',
        self::ApiKeys->value => 'accepts API keys',
        self::SignatureNonces->value => 'accepts signed requests',
        self::StoredFiles->value => 'receives or makes files',
        self::PushDevices->value => 'sends pushes',
        self::Cache->value => 'keeps its cache in the database',
        self::FeatureFlags->value => 'has a route with ->feature(…)',
        self::BackgroundJobs->value => 'works in the background',
        self::UserSessions->value => 'opens sessions',
        self::SessionRevocations->value => 'opens sessions',
        self::SessionStore->value => 'opens sessions',
        self::PendingSignIns->value => 'opens sessions',
        self::MfaEnrollments->value => 'opens sessions',
    ];

    /** What writes the file of each table. */
    private const array COMMANDS = [
        self::TransactionLocks->value => 'orbel update',
        self::RateLimits->value => 'orbel update',
        self::Locks->value => 'orbel update',
        self::ScheduledTasks->value => 'orbel update',
        self::IdempotencyKeys->value => 'orbel add idempotency',
        self::ReceivedWebhooks->value => 'orbel add webhooks',
        self::ApiKeys->value => 'orbel add api-keys',
        self::SignatureNonces->value => 'orbel add api-keys',
        self::StoredFiles->value => 'orbel add files',
        self::PushDevices->value => 'orbel add push',
        self::Cache->value => 'orbel add cache',
        self::FeatureFlags->value => 'orbel add feature-flags',
        self::BackgroundJobs->value => 'orbel add jobs',
        self::UserSessions->value => 'orbel add auth',
        self::SessionRevocations->value => 'orbel add auth',
        self::SessionStore->value => 'orbel add auth',
        self::PendingSignIns->value => 'orbel add auth',
        self::MfaEnrollments->value => 'orbel add auth',
    ];

    #[Override]
    public function file(): string
    {
        $folder = in_array($this, self::OF_EVERY_PROJECT, true) ? 'stubs/every-project' : 'stubs';

        return __DIR__ . "/{$folder}/{$this->value}";
    }

    #[Override]
    public function advice(): string
    {
        [$use, $command] = [self::USES[$this->value], self::COMMANDS[$this->value]];

        return "This project {$use}, and its table is not in migrations/. Run: {$command} (K18)";
    }
}
