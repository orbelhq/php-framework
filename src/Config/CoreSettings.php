<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;
use Orbel\Observability\Log;
use Orbel\Observability\MemoryLimit;

/** @internal */
final readonly class CoreSettings
{
    /** What the classes of the project receive. */
    public Settings $ofTheProject;

    public StoreSettings $stores;

    public ObservationSettings $observation;

    public DocumentationSettings $documentation;

    private SettingValues $values;

    /** @param array<string> $given */
    public function __construct(array $given)
    {
        $this->ofTheProject = new Settings($given);
        $this->values = new SettingValues($given);
        $this->stores = new StoreSettings($this->values);
        $this->observation = new ObservationSettings($this->values);
        $this->documentation = new DocumentationSettings($this->values);
    }

    /**
     * Without a word, the usual value would stay in silence (L9).
     *
     * @param list<string> $others the settings of the packages
     */
    public function warnAboutMisspelledNames(array $others): void
    {
        foreach (array_keys($this->values->given) as $given) {
            // PHP makes a number of a name such as `123`.
            $meant = SettingName::meantBy((string) $given, $others);

            if ($meant === null) {
                continue;
            }

            $fields = ['setting.given' => $given, 'setting.expected' => $meant];
            Log::warn('settings.unknown', 'The name of a setting is almost right', $fields);
        }
    }

    public function check(): void
    {
        $this->refuseOpenMetrics();
        $this->workerMetricsAddress();
        $this->observation->logger();
        $this->observation->traces();
        $this->documentation->isPublic();
        $this->connections();
        $this->memoryLimit();
        $this->allowedPrivateHosts();
        $this->databaseUrl();
        $this->trustedProxies();
        $this->stores->check();
        $this->encryptionKeys();
        $this->email();
        $this->backupDays();
        $this->sessionDays();
        $this->sessionsPerUser();
        $this->requestsPerMinute();
        $this->signInsPerIp();
    }

    /** A forgotten setting never opens anything: without `local`, it is a server. */
    public function isLocal(): bool
    {
        return $this->values->text(SettingName::Environment) === 'local';
    }

    public function port(): int
    {
        return $this->number(SettingName::Port, 8_000, 65_535);
    }

    private function refuseOpenMetrics(): void
    {
        if ($this->port() === $this->metricsPort()) {
            throw new InvalidArgumentException(
                'PORT and METRICS_PORT have the same number, so the callers of the API would read the metrics. '
                . 'Change METRICS_PORT (O17).',
            );
        }
    }

    /** @return string of the internal network, never the one of the callers of the API (O17) */
    public function metricsHost(): string
    {
        return $this->values->text(SettingName::MetricsHost, '127.0.0.1');
    }

    public function metricsPort(): int
    {
        return $this->number(SettingName::MetricsPort, 9_464, 65_535);
    }

    /** @return string where the worker shows its health and its numbers */
    public function workerMetricsAddress(): string
    {
        return $this->onTheInternalNetwork($this->number(SettingName::MetricsWorkerPort, 9_465, 65_535));
    }

    /** @return string where the server shows its numbers */
    public function metricsAddress(): string
    {
        return $this->onTheInternalNetwork($this->metricsPort());
    }

    /** An IPv6 address takes brackets before its port. */
    private function onTheInternalNetwork(int $port): string
    {
        $host = $this->metricsHost();

        return str_contains($host, ':') ? "[{$host}]:{$port}" : "{$host}:{$port}";
    }

    /** @return int how many requests use the database at once */
    public function connections(): int
    {
        return $this->number(SettingName::DatabaseConnections, 16, 1_000);
    }

    public function memoryLimit(): MemoryLimit
    {
        return MemoryLimit::of($this->values->text(SettingName::MemoryLimit));
    }

    public function databaseUrl(): string
    {
        return $this->values->required(
            SettingName::DatabaseUrl,
            'the address of the database, such as sqlite:data/app.db',
        );
    }

    /** The main database until another one is given. */
    public function replicaUrl(): string
    {
        return $this->values->text(SettingName::DatabaseReplicaUrl, $this->databaseUrl());
    }

    /** @return list<string> the websites that can call the API from a browser */
    public function allowedOrigins(): array
    {
        return self::separated($this->values->text(SettingName::AllowedOrigins));
    }

    /** @return list<string> each `machine:port` of your network */
    public function allowedPrivateHosts(): array
    {
        $hosts = self::separated($this->values->text(SettingName::AllowedPrivateHosts));

        foreach ($hosts as $host) {
            if (preg_match('/\A[^\s:\/]+:\d{1,5}\z/', $host) !== 1) {
                throw new InvalidArgumentException(
                    "ALLOWED_PRIVATE_HOSTS holds \"{$host}\". Write machine:port, with commas between them (P2).",
                );
            }
        }

        return $hosts;
    }

    /** How long the folder `backups` keeps a copy (G11). */
    public function backupDays(): int
    {
        return $this->number(SettingName::BackupDays, 30, 3_650);
    }

    public function sessionDays(): int
    {
        return $this->number(SettingName::SessionDays, 1, 365);
    }

    public function sessionsPerUser(): int
    {
        return $this->number(SettingName::SessionsPerUser, 100, 10_000);
    }

    public function requestsPerMinute(): int
    {
        return $this->number(SettingName::RequestsPerMinute, 600, 1_000_000);
    }

    public function signInsPerIp(): int
    {
        return $this->number(SettingName::SignInsPerIp, 100, 1_000_000);
    }

    /** @return list<string> */
    public function trustedProxies(): array
    {
        $given = $this->isLocal()
            ? $this->values->text(SettingName::TrustedProxies, 'none')
            : $this->values->required(
                SettingName::TrustedProxies,
                'the addresses of your proxies, such as 10.0.0.0/8, or none',
            );

        return $given === 'none' ? [] : self::separated($given);
    }

    /** @return list<string> the keys of `Crypt`, the new one first, and none when it is not given */
    public function encryptionKeys(): array
    {
        $keys = array_map(
            static fn(string $key): string => (string) base64_decode($key, true),
            self::separated($this->values->text(SettingName::EncryptionKey)),
        );

        if (array_any($keys, static fn(string $key): bool => strlen($key) !== 32)) {
            throw new InvalidArgumentException(
                'ENCRYPTION_KEY holds a key that is not 32 bytes in base64. Make one with: openssl rand -base64 32. '
                . 'To change it, write the new one, a comma, then the old one (J56).',
            );
        }

        return $keys;
    }

    /** @return ?EmailSettings null when the project gives no mail server */
    public function email(): ?EmailSettings
    {
        $url = $this->values->text(SettingName::EmailUrl);

        return $url === '' ? null : EmailSettings::of(
            $url,
            $this->values->required(SettingName::EmailFrom, 'the address that writes the e-mails'),
        );
    }

    /** @return string empty when it is not given: only a project that sends webhooks needs it */
    public function webhookSendingKey(): string
    {
        return $this->values->text(SettingName::WebhookSendingKey);
    }

    /** @return string empty when it is not given: only a project that accepts API keys needs it */
    public function apiKeyPrefix(): string
    {
        return $this->values->text(SettingName::ApiKeyPrefix);
    }

    private function number(SettingName $name, int $usual, int $max): int
    {
        $given = $this->values->text($name, (string) $usual);
        $number = filter_var($given, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);

        if (!is_int($number)) {
            throw new InvalidArgumentException("{$name->value} is a number from 1 to {$max}, not \"{$given}\" (P2).");
        }

        return $number;
    }

    /** @return list<string> what is between the commas */
    private static function separated(string $given): array
    {
        return $given === '' ? [] : array_map(trim(...), explode(',', $given));
    }
}
