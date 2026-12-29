<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Application\Caller;

final readonly class TrialQueries
{
    public function getUnwritable(Caller $caller): UnwritableView
    {
        return new UnwritableView("\xff");
    }

    public function getPause(Caller $caller, int $seconds): PauseView
    {
        sleep(max(0, $seconds));

        return new PauseView($seconds);
    }
}
