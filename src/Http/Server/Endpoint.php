<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;

/**
 * What answers at one address.
 *
 * @internal
 */
interface Endpoint
{
    /** @throws Problem when this address does not accept who calls */
    public function admit(RequestScope $scope, Caller $caller): AdmittedRequest;
}
