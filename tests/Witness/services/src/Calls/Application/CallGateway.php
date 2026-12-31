<?php

declare(strict_types=1);

namespace Relay\Calls\Application;

interface CallGateway
{
    public function call(MakeCallInput $call): ServiceAnswerView;
}
