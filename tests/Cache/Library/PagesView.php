<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache\Library;

use Orbel\Application\View;

/** Nothing says what this list holds. */
final readonly class PagesView extends View
{
    /** @param list<int> $pages */
    public function __construct(public array $pages) {}
}
