<?php

declare(strict_types=1);

namespace Errands\Services\Application;

interface ServiceGateway
{
    /** @return int the size of the body of the answer */
    public function call(string $url, SendCallInput $call): int;

    /** @return int the size of the body of the answer */
    public function callWithMoreTime(string $url): int;
}
