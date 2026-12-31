<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Closure;
use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Config\Settings;
use Orbel\Files\ActionFiles;
use Orbel\Files\StoredFileReader;
use Orbel\Http\Server\Middlewares;
use Orbel\Http\Webhooks\ReceivedWebhooks;
use Orbel\Http\Webhooks\WebhookVerifier;
use Orbel\Routing\Route;
use Orbel\Routing\RouteTransaction;
use Orbel\Routing\WebhookService;

/**
 * Builds at the start all that a route names, so that no request finds a mistake of the project.
 *
 * @internal
 */
final readonly class EndpointBuilder
{
    /** @param Closure(class-string): object $build gives a class of the project */
    public function __construct(
        private Closure $build,
        private Settings $settings,
        private ActionRunner $runner,
        private RouteTransaction $transaction,
        private ReceivedWebhooks $received,
        private ActionFiles $files,
        private StoredFileReader $stored,
    ) {}

    public function of(Route $route): Endpoint
    {
        $call = $route->call();

        return match (true) {
            $call !== null => $this->ofAction($route, $call),
            $route->webhook !== null => $this->ofWebhook($route, $route->webhook),
            default => throw new LogicException("{$route->path} has no action."),
        };
    }

    public function ofAction(Route $route, ActionMethod $call): ActionEndpoint
    {
        $answer = $route->sendsFile ? new FileAnswer($this->stored, $route->isPublic) : new ViewAnswer($route);

        return ActionEndpoint::of($route, $call, $this->build, $this->runner, $answer);
    }

    /** @param list<class-string> $names */
    public function middlewares(array $names): Middlewares
    {
        return Middlewares::of($names, $this->build);
    }

    private function ofWebhook(Route $route, WebhookService $service): WebhookEndpoint
    {
        return new WebhookEndpoint(
            $route,
            WebhookVerifier::of($service, $this->settings, $this->build),
            array_map(fn(string $action): WebhookAction => WebhookAction::of($action, $this->build), $service->actions),
            $this->transaction,
            $this->received,
            $this->files,
        );
    }
}
