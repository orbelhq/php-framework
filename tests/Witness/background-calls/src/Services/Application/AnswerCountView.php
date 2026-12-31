<?php

declare(strict_types=1);

namespace Errands\Services\Application;

use Orbel\Application\View;

final readonly class AnswerCountView extends View
{
    public function __construct(public int $count, public int $bytes) {}
}
