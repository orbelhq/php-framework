<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\Problem;
use Orbel\Security\Authentication;

/**
 * What answers at one address.
 *
 * @internal
 */
interface Endpoint
{
    /** @throws Problem when this address does not accept who calls */
    public function admit(RequestScope $scope, Authentication $known): AdmittedRequest;
}
