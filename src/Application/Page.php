<?php

declare(strict_types=1);

namespace Orbel\Application;

/** @template T of View */
final readonly class Page
{
    /**
     * `nextCursor` is null on the last page.
     *
     * @internal
     * @param list<T> $items
     */
    public function __construct(public array $items, public ?string $nextCursor) {}
}
