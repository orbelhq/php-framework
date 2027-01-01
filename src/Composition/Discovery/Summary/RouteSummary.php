<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery\Summary;

use Orbel\Application\ActionSignature;
use Orbel\Files\AcceptedFiles;
use Orbel\Files\File;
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

    /** @var ?class-string what answers while the feature is closed */
    public ?string $otherwise;

    /** @var list<LimitSummary> */
    public array $limits;

    /** @var ?string the field whose user nobody can try many passwords on */
    public ?string $signInField;

    /** @var list<FileSummary> */
    public array $files;

    /** For the whole request, files included. */
    public int $maxBodyBytes;

    /** @var ?int null for what is not a list */
    public ?int $maxPageSize;

    public int $timeoutSeconds;

    public ?DeprecationSummary $deprecation;

    /** @var ?string what an AI reads to choose it, null when no AI sees it */
    public ?string $tool;

    public function __construct(Route $route)
    {
        $this->domain = $route->domain;
        [$this->method, $this->path] = [$route->method, $route->path];
        [$this->action, $this->actionMethod] = [$route->action, $route->actionMethod];
        $this->webhookActions = (object) ($route->webhook->actions ?? []);
        $this->access = Access::to($route);
        $this->guards = $route->guards;
        $this->accepts = $route->programs;
        $this->recentLogin = $route->asksRecentLogin;
        $this->withoutMfa = $route->isWithoutMfa;
        $this->feature = $route->feature?->name;
        $this->otherwise = $route->feature?->otherwise()?->action;
        $this->limits = array_map(LimitSummary::of(...), $route->limits);
        $this->signInField = $route->signInField;
        $this->files = FileSummary::listOf(self::filesOf($route));
        $this->maxBodyBytes = self::maxBodyBytesOf($route);
        $this->maxPageSize = $route->call()?->givesAPage() === true ? $route->maxItems : null;
        $this->timeoutSeconds = $route->timeoutSeconds;
        $this->deprecation = $route->deprecation === null ? null : DeprecationSummary::of($route->deprecation);
        $this->tool = $route->tool;
    }

    private static function maxBodyBytesOf(Route $route): int
    {
        return AcceptedFiles::maxBytesOfForm(self::filesOf($route), $route->maxBytes);
    }

    /** @return array<string, File> by field */
    private static function filesOf(Route $route): array
    {
        $call = $route->call();

        return $call === null ? [] : AcceptedFiles::of(ActionSignature::of($call, $route->path)->input);
    }
}
