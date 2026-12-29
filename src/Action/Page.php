<?php

declare(strict_types=1);

namespace Orbel\Action;

/** @template T of View */
final readonly class Page
{
    /**
     * @internal
     * @param list<T> $items
     */
    public function __construct(public array $items, public ?string $nextCursor) {}
}
