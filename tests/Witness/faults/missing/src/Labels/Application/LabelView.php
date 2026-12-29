<?php

declare(strict_types=1);

namespace Missing\Labels\Application;

use Orbel\Application\View;

final readonly class LabelView extends View
{
    public function __construct(public string $text) {}
}
