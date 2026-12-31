<?php

declare(strict_types=1);

namespace Errands\Calls\Application;

use Errands\Calls\Domain\CallId;
use Orbel\Application\View;

final readonly class CallView extends View
{
    public function __construct(public CallId $id) {}
}
