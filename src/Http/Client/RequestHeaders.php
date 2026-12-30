<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use LogicException;
use SensitiveParameter;

/** @internal */
final readonly class RequestHeaders
{
    private const array OF_THE_CORE = [
        'host', 'content-length', 'transfer-encoding', 'connection', 'traceparent', 'tracestate',
    ];

    /** @param array<string, string> $values by name, in lower case */
    public function __construct(#[SensitiveParameter] private array $values = []) {}

    /** @param array<string, string> $headers */
    public function with(#[SensitiveParameter] array $headers): self
    {
        foreach ($headers as $name => $value) {
            self::check($name, $value);
        }

        return new self([...$this->values, ...array_map(trim(...), array_change_key_case($headers))]);
    }

    /** The project can choose another value, such as `application/vnd.api+json` for JSON. */
    public function withDefault(string $name, string $value): self
    {
        return $this->value($name) === '' ? $this->with([$name => $value]) : $this;
    }

    public function has(string $name): bool
    {
        return isset($this->values[strtolower($name)]);
    }

    public function value(string $name): string
    {
        return $this->values[strtolower($name)] ?? '';
    }

    /** @return list<string> as curl reads them: it forgets an empty value without a semicolon */
    public function lines(): array
    {
        return array_map(
            static fn(string $name, string $value): string => $value === '' ? "{$name};" : "{$name}: {$value}",
            array_keys($this->values),
            array_values($this->values),
        );
    }

    /** The sentence never holds the value: it can open the service. */
    private static function check(string $name, #[SensitiveParameter] string $value): void
    {
        if (preg_match('/\A[!#$%&\'*+.^_`|~0-9a-z-]+\z/i', $name) !== 1 || preg_match('/[\r\n\0]/', $value) === 1) {
            throw new LogicException("The name of the header \"{$name}\" is wrong, or its value has two lines (B45).");
        }

        if (in_array(strtolower($name), self::OF_THE_CORE, true)) {
            throw new LogicException("The core writes the header {$name} of a call. Remove it (B45).");
        }
    }
}
