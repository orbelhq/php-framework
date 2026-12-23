<?php

declare(strict_types=1);

namespace Orbel\Routing;

/**
 * A route at its place in the tree, with what the start of the API prepared to answer it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Endpoint
{
    /**
     * @param int|null $version the version of the API that serves the route
     * @param Action $action the handler, with its input read from its types
     */
    public function __construct(public Route $route, public ?int $version, public Action $action) {}

    /**
     * The media types of the body that the route reads.
     */
    public function mediaTypes(): string
    {
        return $this->action->params?->takesFiles() === true
            ? 'application/json, multipart/form-data'
            : 'application/json';
    }

    /**
     * The parameters of the path in the parts of the path of a request: `['id' => 7]`.
     *
     * @param list<string> $parts
     *
     * @return array<string, int|string>
     */
    public function parameters(array $parts): array
    {
        $values = [];

        foreach ($this->action->segments as $index => $segment) {
            if ($segment->isParameter()) {
                $values[$segment->text] = $segment->kind === 'int' ? (int) $parts[$index] : $parts[$index];
            }
        }

        return $values;
    }
}
