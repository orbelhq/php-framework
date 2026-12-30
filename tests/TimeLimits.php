<?php

declare(strict_types=1);

namespace Orbel\Tests;

use Override;
use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/** Takes away the limit that a route gave to the program, so that it does not stop the tests that follow. */
final class TimeLimits implements Extension, FinishedSubscriber
{
    #[Override]
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $facade->registerSubscriber($this);
    }

    #[Override]
    public function notify(Finished $event): void
    {
        set_time_limit(0);
    }
}
