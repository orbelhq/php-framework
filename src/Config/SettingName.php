<?php

declare(strict_types=1);

namespace Orbel\Config;

/** @internal */
enum SettingName: string
{
    /** A shorter name is too close to the ones of other programs, such as `HOST` for `PORT`. */
    private const int SHORTEST_TO_GUESS = 8;

    private const int MOST_WRONG_LETTERS = 2;

    case AllowedOrigins = 'ALLOWED_ORIGINS';
    case AllowedPrivateHosts = 'ALLOWED_PRIVATE_HOSTS';
    case ApiKeyPrefix = 'API_KEY_PREFIX';
    case BackupStore = 'BACKUP_STORE';
    case CacheStore = 'CACHE_STORE';
    case DatabaseConnections = 'DATABASE_CONNECTIONS';
    case DatabaseReplicaUrl = 'DATABASE_REPLICA_URL';
    case DatabaseUrl = 'DATABASE_URL';
    case EmailFrom = 'EMAIL_FROM';
    case EmailUrl = 'EMAIL_URL';
    case EncryptionKey = 'ENCRYPTION_KEY';
    case Environment = 'ENVIRONMENT';
    case FileStore = 'FILE_STORE';
    case IdempotencyStore = 'IDEMPOTENCY_STORE';
    case LockStore = 'LOCK_STORE';
    case LogHiddenFields = 'LOG_HIDDEN_FIELDS';
    case LogLevel = 'LOG_LEVEL';
    case MemcachedUrl = 'MEMCACHED_URL';
    case MemoryLimit = 'MEMORY_LIMIT';
    case MetricsHost = 'METRICS_HOST';
    case MetricsPort = 'METRICS_PORT';
    case MetricsWorkerPort = 'METRICS_WORKER_PORT';
    case OtlpEndpoint = 'OTEL_EXPORTER_OTLP_ENDPOINT';
    case Port = 'PORT';
    case RateLimitStore = 'RATE_LIMIT_STORE';
    case RedisUrl = 'REDIS_URL';
    case RequestsPerMinute = 'REQUESTS_PER_MINUTE';
    case S3AccessKeyId = 'S3_ACCESS_KEY_ID';
    case S3Bucket = 'S3_BUCKET';
    case S3Region = 'S3_REGION';
    case S3SecretAccessKey = 'S3_SECRET_ACCESS_KEY';
    case S3Url = 'S3_URL';
    case SentryDsn = 'SENTRY_DSN';
    case ServiceName = 'SERVICE_NAME';
    case ServiceVersion = 'SERVICE_VERSION';
    case SessionDays = 'SESSION_DAYS';
    case SessionStore = 'SESSION_STORE';
    case SessionsPerUser = 'SESSIONS_PER_USER';
    case SignInsPerIp = 'SIGN_INS_PER_IP';
    case TrustedProxies = 'TRUSTED_PROXIES';
    case WebhookSendingKey = 'WEBHOOK_SENDING_KEY';

    /** The one that somebody probably meant, or `null` when this name is right, or is not one of the core. */
    public static function meantBy(string $given): ?self
    {
        if (self::tryFrom($given) !== null) {
            return null;
        }

        return array_find(self::cases(), static fn(self $name): bool => $name->isCloseTo(strtoupper($given)));
    }

    private function isCloseTo(string $given): bool
    {
        return strlen($this->value) >= self::SHORTEST_TO_GUESS
            && levenshtein($this->value, $given) <= self::MOST_WRONG_LETTERS;
    }
}
