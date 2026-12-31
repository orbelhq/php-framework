<?php

declare(strict_types=1);

namespace Errands\Services\Application;

use Orbel\Application\View;

final readonly class KeptAnswerView extends View
{
    public function __construct(public int $bytes) {}
}
