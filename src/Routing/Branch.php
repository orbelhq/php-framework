<?php

declare(strict_types=1);

namespace Orbel\Routing;

use InvalidArgumentException;

/**
 * A place in the tree of the paths: the segments that may follow, and the routes that end there.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Branch
{
    /** @var array<string, Endpoint> the routes of the path, by method */
    public array $endpoints = [];

    /** @var array<array-key, self> */
    private array $literals = [];

    private ?Segment $parameter = null;

    private ?self $next = null;

    /**
     * The place that a segment of a declared path leads to.
     *
     * @throws InvalidArgumentException when another path has a different parameter here: one would never be reached, or
     *     by surprise
     */
    public function grow(Segment $segment): self
    {
        return $segment->isParameter()
            ? $this->growParameter($segment)
            : $this->literals[$segment->text] ??= new self();
    }

    private function growParameter(Segment $segment): self
    {
        $this->parameter ??= $segment;

        if ([$this->parameter->kind, $this->parameter->text] !== [$segment->kind, $segment->text]) {
            throw new InvalidArgumentException(sprintf(
                'The parameter %s (%s) is %s (%s) in another path: write them the same.',
                ...[$segment->text, $segment->kind, $this->parameter->text, $this->parameter->kind],
            ));
        }

        return $this->next ??= new self();
    }

    /**
     * The places that a part of the path of a request leads to, a literal first.
     *
     * @return list<self>
     */
    public function follow(string $part): array
    {
        $literal = $this->literals[$part] ?? null;
        $taken = $this->parameter?->takes($part) === true ? $this->next : null;

        return array_values(array_filter([$literal, $taken]));
    }
}
