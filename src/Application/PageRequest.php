<?php

declare(strict_types=1);

namespace Orbel\Application;

/** The page that a caller asks for: an input receives it with the field `public PageRequest $page`. */
final readonly class PageRequest
{
    public const int MAX = 100;

    /** @internal */
    public function __construct(public int $limit = 20, public string $cursor = '') {}
}
