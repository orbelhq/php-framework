<?php

declare(strict_types=1);

namespace Orbel\Validation\Schema;

use JsonSerializable;
use Override;

/**
 * What a value can be, with the words of JSON Schema 2020-12.
 *
 * @internal
 */
final readonly class Schema implements JsonSerializable
{
    /** @param array<string, mixed> $keywords */
    public function __construct(private array $keywords = []) {}

    public function with(string $keyword, mixed $value): self
    {
        return new self([...$this->keywords, $keyword => $value]);
    }

    public function without(string $keyword): self
    {
        return new self(array_diff_key($this->keywords, [$keyword => null]));
    }

    /** An empty one accepts everything, and is an object too. */
    #[Override]
    public function jsonSerialize(): object
    {
        return (object) $this->keywords;
    }
}
