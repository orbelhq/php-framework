<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Orbel\Http\Message\Problem;
use Orbel\Http\Server\AdmittedRequest;
use Orbel\Http\Server\RequestScope;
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
