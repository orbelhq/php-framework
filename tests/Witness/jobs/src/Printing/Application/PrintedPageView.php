<?php

declare(strict_types=1);

namespace Printshop\Printing\Application;

use Orbel\Application\View;

final readonly class PrintedPageView extends View
{
    public function __construct(public string $texts, public string $callerId) {}
}
