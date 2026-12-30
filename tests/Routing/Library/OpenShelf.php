<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Application\Caller;
use Orbel\Security\NewSession;
use Orbel\Security\Sessions;

final readonly class OpenShelf
{
    public function __construct(private Sessions $sessions) {}

    public function run(Caller $caller): NewSession
    {
        return $this->sessions->start($caller, 'ada');
    }
}
