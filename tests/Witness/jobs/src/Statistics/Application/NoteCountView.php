<?php

declare(strict_types=1);

namespace Printshop\Statistics\Application;

use Orbel\Application\View;

final readonly class NoteCountView extends View
{
    public function __construct(public int $total) {}
}
