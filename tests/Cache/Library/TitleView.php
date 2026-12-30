<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache\Library;

use Orbel\Application\View;

final readonly class TitleView extends View
{
    public function __construct(public string $title) {}
}
