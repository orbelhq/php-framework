<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use InvalidArgumentException;
use Orbel\Application\ActionMethod;
use Orbel\Application\Caller;
use Orbel\Application\Json;
use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Application\View;
use Orbel\Files\ActionFiles;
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
        private ActionFiles $files,
        private ClockInterface $clock,
    ) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        $name = $words[0] ?? throw new InvalidArgumentException(
            'Write the name of an action, then its fields, such as: run CreateUser email=ada@example.com (L26).',
        );
        $say($this->within($name, ActionFields::sent(array_slice($words, 1)), self::text(...)));
    }

    /**
     * @param array<string> $fields
     * @return View|Page<View>|null what the action gives back
     */
    public function result(string $name, array $fields): View|Page|null
    {
        return $this->within($name, $fields, static fn(View|Page|null $shown): View|Page|null => $shown);
    }

    /**
     * @template T
     * @param array<string> $fields
     * @param Closure(View|Page<View>|null): T $use before the end of the transaction
     * @return T
     */
    private function within(string $name, array $fields, Closure $use): mixed
    {
        $action = ($this->action)($name);
        $method = ActionMethod::of($action::class, 'run');
        $method->views();
        $route = ActionRoute::of($action::class, $this->routes);
        $arguments = ActionFields::of($method, $route->maxItems ?? PageRequest::MAX)->read($fields);
        $caller = Caller::system($this->clock->now());
        $work = static fn(): mixed => $use($method->on($action)($caller, ...$arguments));

        $transaction = fn(): mixed => $route === null
            ? $this->transaction->runAlone($work)
            : $this->transaction->run($route, $work);

        return $this->files->during($action::class, [], $transaction);
    }

    /** @param View|Page<View>|null $shown */
    private static function text(View|Page|null $shown): string
    {
        return $shown === null ? 'Done.' : Json::write($shown);
    }
}
