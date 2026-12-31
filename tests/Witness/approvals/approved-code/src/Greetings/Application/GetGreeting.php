<?php

declare(strict_types=1);

namespace Welcome\Greetings\Application;

use Orbel\Application\Caller;

final readonly class GetGreeting
{
    public function run(Caller $caller): GreetingView
    {
        return new GreetingView('Hello');
    }
}
