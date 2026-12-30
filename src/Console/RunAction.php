<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use InvalidArgumentException;
use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Application\View;
use Orbel\Http\Message\Json;
use Orbel\Routing\ActionMethod;
use Orbel\Routing\Route;
use Orbel\Routing\RouteTransaction;
use Override;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class RunAction implements Command
{
    /**
     * @param Closure(string): object $action gives the one that has this name
     * @param list<Route> $routes
     */
    public function __construct(
        private Closure $action,
        private array $routes,
        private RouteTransaction $transaction,
        private ClockInterface $clock,
    ) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        $name = $words[0] ?? throw new InvalidArgumentException(
            'Write the name of an action, then its fields, such as: run CreateUser email=ada@example.com (L26).',
        );
        $action = ($this->action)($name);
        $method = ActionMethod::of($action::class, 'run');
        $method->view();
        $route = ActionRoute::of($action::class, $this->routes);
        $arguments = ActionFields::of($method, $route->maxItems ?? PageRequest::MAX)->read(array_slice($words, 1));
        $caller = Caller::system($this->clock->now());
        $work = static fn(): string => self::text($method->on($action)($caller, ...$arguments));

        $say($route === null ? $this->transaction->runAlone($work) : $this->transaction->run($route, $work));
    }

    /** @param View|Page<View>|null $shown */
    private static function text(View|Page|null $shown): string
    {
        return $shown === null ? 'Done.' : Json::write($shown);
    }
}
