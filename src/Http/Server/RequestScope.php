<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Limits\RequestLimits;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Observability\Metrics\Steps;
use Orbel\Routing\Matching\RouteMatch;
use Throwable;

/**
 * What one request carries from its address to its answer.
 *
 * @internal
 */
final readonly class RequestScope
{
    public function __construct(
        public Request $request,
        public RouteMatch $match,
        public RequestLimits $limits,
        public Steps $steps,
    ) {}

    /** Empty on the address of a webhook, whose signature replaces the session (B14). */
    public function authorization(): string
    {
        return $this->match->route->webhook === null ? $this->request->header('Authorization') : '';
    }

    /**
     * @template T
     * @param Closure(): T $action
     * @return T
     */
    public function inAction(Closure $action): mixed
    {
        $this->steps->enter(RequestStep::Action);

        try {
            return $action();
        } catch (Throwable $error) {
            // The transaction is undone, and sometimes starts again.
            $this->steps->enter(RequestStep::Transaction);

            throw $error;
        }
    }
}
