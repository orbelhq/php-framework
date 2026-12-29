<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Action\View;

final readonly class NoteCountView extends View
{
    public function __construct(public int $titleLength, public int $textLength) {}
}
