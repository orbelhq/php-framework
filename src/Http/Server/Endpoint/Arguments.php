<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

/**
 * What an action receives after its caller.
 *
 * @internal
 */
final readonly class Arguments
{
    /** @param array<string, mixed> $address the values of the address that are parameters, by name */
    public function __construct(private array $address, private ?object $input) {}

    /** @return list<mixed> */
    public function all(): array
    {
        return [...array_values($this->address), ...($this->input === null ? [] : [$this->input])];
    }

    /** @return array<mixed> by name */
    public function fields(): array
    {
        return $this->address + ($this->input === null ? [] : get_object_vars($this->input));
    }
}
