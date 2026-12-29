<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;
use Orbel\Observability\HiddenFields;
use Orbel\Observability\Level;
use Orbel\Observability\ServiceResource;

/** @internal */
final readonly class Settings
{
    private const array DATABASES = ['sqlite:', 'mysql://', 'postgresql://'];

    /** @param array<string, string> $values */
    public function __construct(private array $values) {}

    public function check(): void
    {
        $this->port();
        $this->logLevel();
        $this->hiddenFields();
        $this->checkDatabase();
        $this->checkProxies();
    }

    /** A forgotten setting never opens anything: without `local`, it is a server. */
    public function isLocal(): bool
    {
        return $this->text('ENVIRONMENT') === 'local';
    }

    public function port(): int
    {
        $given = $this->text('PORT', '8000');
        $port = filter_var($given, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65_535]]);

        if (!is_int($port)) {
            throw new InvalidArgumentException("PORT is a number from 1 to 65535, not \"{$given}\" (P2).");
        }

        return $port;
    }

    public function logLevel(): Level
    {
        return Level::lowest($this->text('LOG_LEVEL', 'info'));
    }

    public function hiddenFields(): HiddenFields
    {
        return new HiddenFields($this->text('LOG_HIDDEN_FIELDS'));
    }

    public function resource(): ServiceResource
    {
        return new ServiceResource(
            $this->text('SERVICE_NAME', 'app'),
            $this->text('SERVICE_VERSION', 'dev'),
            $this->text('ENVIRONMENT', 'production'),
        );
    }

    /** The value holds a password, so the refusal does not repeat it. */
    private function checkDatabase(): void
    {
        $url = $this->neededOnAServer('DATABASE_URL', 'the address of the database');

        $isKnown = array_any(self::DATABASES, static fn(string $start): bool => str_starts_with($url, $start));

        if ($url !== '' && !$isKnown) {
            throw new InvalidArgumentException('DATABASE_URL begins with ' . implode(', ', self::DATABASES) . ' (P2).');
        }
    }

    private function checkProxies(): void
    {
        $meaning = 'the addresses of your proxies, such as 10.0.0.0/8, or none';
        $given = $this->neededOnAServer('TRUSTED_PROXIES', $meaning);

        if ($given === '' || $given === 'none') {
            return;
        }

        foreach (explode(',', $given) as $range) {
            if (!self::isRange(trim($range))) {
                throw new InvalidArgumentException(
                    "TRUSTED_PROXIES holds \"{$range}\", that is not an address. "
                    . 'Write addresses such as 10.0.0.0/8 with commas between them, or none (O13).',
                );
            }
        }
    }

    private static function isRange(string $text): bool
    {
        $parts = explode('/', $text, 2);
        $bits = $parts[1] ?? '0';
        $most = str_contains($parts[0], ':') ? 128 : 32;

        return filter_var($parts[0], FILTER_VALIDATE_IP) !== false && ctype_digit($bits) && (int) $bits <= $most;
    }

    private function neededOnAServer(string $name, string $meaning): string
    {
        $value = $this->text($name);

        if ($value === '' && !$this->isLocal()) {
            throw new InvalidArgumentException("{$name} is missing. Give {$meaning} in an environment variable (P2).");
        }

        return $value;
    }

    private function text(string $name, string $usual = ''): string
    {
        $value = $this->values[$name] ?? '';

        return $value === '' ? $usual : $value;
    }
}
