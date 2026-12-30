<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Application\Caller;

final readonly class Pause
{
    public function run(Caller $caller, PauseInput $input): void
    {
        sleep(max(0, $input->seconds));
    }
}
