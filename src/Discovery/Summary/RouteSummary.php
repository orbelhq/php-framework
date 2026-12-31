<?php

declare(strict_types=1);

namespace Orbel\Discovery\Summary;

use Orbel\Routing\Route;

/** @internal */
final readonly class RouteSummary
{
    /** @var ?string null for an address of the core or of a package */
    public ?string $domain;

    public string $method;

    public string $path;

    /** @var ?class-string null for a webhook, that has `webhookActions` */
    public ?string $action;

    public string $actionMethod;

    /** By type of webhook, empty for the other routes: an empty array of PHP would become a list. */
    public object $webhookActions;

    public Access $access;

    /** @var list<class-string> */
    public array $guards;

    /** @var list<class-string> */
    public array $accepts;

    public bool $recentLogin;

    public bool $withoutMfa;

    public ?string $feature;

    /** @var list<LimitSummary> */
    public array $limits;

    /** @var ?string the field whose user nobody can try many passwords on */
    public ?string $signInField;

    public int $timeoutSeconds;

    public function __construct(Route $route)
    {
        $this->domain = $route->domain;
        $this->method = $route->method;
        $this->path = $route->path;
        $this->action = $route->action;
        $this->actionMethod = $route->actionMethod;
        $this->webhookActions = (object) ($route->webhook->actions ?? []);
        $this->access = Access::to($route);
        $this->guards = $route->guards;
        $this->accepts = $route->programs;
        $this->recentLogin = $route->asksRecentLogin;
        $this->withoutMfa = $route->isWithoutMfa;
        $this->feature = $route->feature?->name;
        $this->limits = array_map(LimitSummary::of(...), $route->limits);
        $this->signInField = $route->signInField;
        $this->timeoutSeconds = $route->timeoutSeconds;
    }
}
