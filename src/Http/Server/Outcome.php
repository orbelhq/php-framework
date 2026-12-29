<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Response;

/** @internal */
final readonly class Outcome
{
    /**
     * @param string $route the address as its route writes it, when one was found
     * @param string $errorCode the code of the error, when there is one
     */
    public function __construct(public Response $response, public string $route = '', public string $errorCode = '') {}

    public static function refused(Problem $problem, string $route = ''): self
    {
        return new self($problem->response(), $route, $problem->errorCode);
    }
}
