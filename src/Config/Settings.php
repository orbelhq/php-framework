<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;
use Orbel\Observability\HiddenFields;
use Orbel\Observability\Level;
use Orbel\Observability\Log;
use Orbel\Observability\Logger;
use Orbel\Observability\Output;
use Orbel\Observability\ServiceResource;

/** @internal */
final readonly class Settings
{
    /** @param array<string> $values */
    public function __construct(private array $values) {}

    public function check(): void
    {
        $this->warnAboutMisspelledNames();
        $this->port();
        $this->logger();
        $this->connections();
        $this->allowedPrivateHosts();
        $this->databaseUrl();
        $this->trustedProxies();
        $this->isIdempotencyEnabled();
        $this->encryptionKeys();
        $this->checkSessionStore();
        $this->sessionDays();
        $this->sessionsPerUser();
        $this->checkRateLimitStore();
        $this->requestsPerMinute();
        $this->signInsPerIp();
    }

    /** A forgotten setting never opens anything: without `local`, it is a server. */
    public function isLocal(): bool
    {
        return $this->text(SettingName::Environment) === 'local';
    }

    public function port(): int
    {
        return $this->number(SettingName::Port, 8_000, 65_535);
    }

    /** @return int how many requests use the database at once */
    public function connections(): int
    {
        return $this->number(SettingName::DatabaseConnections, 16, 1_000);
    }

    public function databaseUrl(): string
    {
        $address = $this->text(SettingName::DatabaseUrl);

        return $address !== '' ? $address : throw self::missing(
            SettingName::DatabaseUrl,
            'the address of the database, such as sqlite:data/app.db',
        );
    }

    /** The main database until another one is given. */
    public function replicaUrl(): string
    {
        return $this->text(SettingName::DatabaseReplicaUrl, $this->databaseUrl());
    }

    /** @return list<string> the websites that can call the API from a browser */
    public function allowedOrigins(): array
    {
        return self::separated($this->text(SettingName::AllowedOrigins));
    }

    /** @return list<string> each `machine:port` of your network */
    public function allowedPrivateHosts(): array
    {
        $hosts = self::separated($this->text(SettingName::AllowedPrivateHosts));

        foreach ($hosts as $host) {
            if (preg_match('/\A[^\s:\/]+:\d{1,5}\z/', $host) !== 1) {
                throw new InvalidArgumentException(
                    "ALLOWED_PRIVATE_HOSTS holds \"{$host}\". Write machine:port, with commas between them (P2).",
                );
            }
        }

        return $hosts;
    }

    public function logger(): Logger
    {
        $service = new ServiceResource(
            $this->text(SettingName::ServiceName, 'app'),
            $this->text(SettingName::ServiceVersion, 'dev'),
            $this->text(SettingName::Environment, 'production'),
        );
        $lowest = Level::lowest($this->text(SettingName::LogLevel, 'info'));

        $hidden = new HiddenFields($this->text(SettingName::LogHiddenFields));

        return new Logger(Output::standard(), $service, $lowest, $hidden);
    }

    public function isIdempotencyEnabled(): bool
    {
        return match ($this->text(SettingName::IdempotencyStore)) {
            '' => false,
            'database' => true,
            'redis' => throw new InvalidArgumentException(
                'IDEMPOTENCY_STORE is "redis", and this version only keeps the keys in the database. '
                    . 'Write database, or remove the line (T2).',
            ),
            default => throw new InvalidArgumentException(
                'IDEMPOTENCY_STORE is database, or is not given when the API keeps no Idempotency-Key (T2).',
            ),
        };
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

    public function checkSessionStore(): void
    {
        $this->refuseOtherStore(SettingName::SessionStore, 'keeps the sessions', 'J12');
    }

    public function checkRateLimitStore(): void
    {
        $this->refuseOtherStore(SettingName::RateLimitStore, 'counts the requests', 'H19');
    }

    /** Without a word, the usual value would stay in silence (L9). */
    private function warnAboutMisspelledNames(): void
    {
        foreach (array_keys($this->values) as $given) {
            // PHP makes a number of a name such as `123`.
            $meant = SettingName::meantBy((string) $given);

            if ($meant === null) {
                continue;
            }

            $fields = ['setting.given' => $given, 'setting.expected' => $meant->value];
            Log::warn('settings.unknown', 'The name of a setting is almost right', $fields);
        }
    }

    private function refuseOtherStore(SettingName $name, string $work, string $rule): void
    {
        $store = $this->text($name, 'database');

        if ($store !== 'database') {
            throw new InvalidArgumentException(
                "{$name->value} is \"{$store}\", and this version only {$work} in the database. "
                . "Write database, or remove the line ({$rule}).",
            );
        }
    }

    /** @return list<string> */
    public function trustedProxies(): array
    {
        $given = $this->text(SettingName::TrustedProxies, $this->isLocal() ? 'none' : '');

        if ($given === '') {
            throw self::missing(
                SettingName::TrustedProxies,
                'the addresses of your proxies, such as 10.0.0.0/8, or none',
            );
        }

        return $given === 'none' ? [] : self::separated($given);
    }

    /** @return list<string> the keys of `Crypt`, the new one first, and none when it is not given */
    public function encryptionKeys(): array
    {
        $keys = array_map(
            static fn(string $key): string => (string) base64_decode($key, true),
            self::separated($this->text(SettingName::EncryptionKey)),
        );

        if (array_any($keys, static fn(string $key): bool => strlen($key) !== 32)) {
            throw new InvalidArgumentException(
                'ENCRYPTION_KEY holds a key that is not 32 bytes in base64. Make one with: openssl rand -base64 32. '
                . 'To change it, write the new one, a comma, then the old one (J56).',
            );
        }

        return $keys;
    }

    private static function missing(SettingName $name, string $meaning): InvalidArgumentException
    {
        return new InvalidArgumentException(
            "{$name->value} is missing. Give {$meaning} in an environment variable (P2).",
        );
    }

    private function number(SettingName $name, int $usual, int $max): int
    {
        $given = $this->text($name, (string) $usual);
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

    private function text(SettingName $name, string $usual = ''): string
    {
        $value = $this->values[$name->value] ?? '';

        return $value === '' ? $usual : $value;
    }
}
