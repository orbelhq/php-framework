<?php

declare(strict_types=1);

namespace Orbel\Application;

final readonly class PageRequest
{
    public const int MAX = 100;

    /** @internal */
    public function __construct(public int $limit = 20, public string $cursor = '') {}
}
