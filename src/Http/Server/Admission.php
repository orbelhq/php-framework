<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Server\Endpoint\Endpoints;
use Orbel\Http\Server\Limits\RateLimiter;
use Orbel\Http\Server\Limits\RequestLimits;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Routing\Route;

/**
 * Says who calls, counts the request, then asks the address whether it accepts this caller.
 *
 * @internal
 */
final readonly class Admission
{
    public function __construct(
        private CallerRecognition $callers,
        private RateLimiter $limits,
        private Endpoints $endpoints,
    ) {}

    public function limitsOf(Route $route): RequestLimits
    {
        return $this->limits->forRequest($route);
    }

    public function of(RequestScope $scope): AdmittedRequest
    {
        $scope->steps->enter(RequestStep::Caller);
        $known = $this->callers->of($scope);
        $scope->steps->enter(RequestStep::DefaultLimit);
        $scope->limits->countForEveryRoute($known);

        $admitted = $this->endpoints->of($scope->match, $known->caller)->admit($scope, $known);
        $this->callers->noteUse($scope, $known);

        return $admitted;
    }
}
