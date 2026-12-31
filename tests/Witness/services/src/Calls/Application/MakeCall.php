<?php

declare(strict_types=1);

namespace Relay\Calls\Application;

use Orbel\Application\Caller;

final readonly class MakeCall
{
    public function __construct(private CallGateway $services) {}

    public function run(Caller $caller, MakeCallInput $input): ServiceAnswerView
    {
        return $this->services->call($input);
    }
}
