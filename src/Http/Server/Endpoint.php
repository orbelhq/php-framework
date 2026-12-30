<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Application\Json;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\Identifier;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Routing\ActionMethod;
use Orbel\Routing\Route;
use Orbel\Security\NewSession;

/** @internal */
final readonly class Endpoint
{
    /** @param Closure(mixed...): (View|Page<View>|null) $action */
    private function __construct(
        private Route $route,
        public ArgumentResolver $input,
        private Closure $action,
        public Guards $guards,
        public Middlewares $middlewares,
    ) {}

    /** @param Closure(class-string): object $build gives the action, the guards and the middlewares of a route */
    public static function of(Route $route, ActionMethod $call, Closure $build): self
    {
        return new self(
            $route,
            ArgumentResolver::of($route, $call),
            $call->on($build($call->action)),
            Guards::of($route->guards, $build),
            Middlewares::of($route->middlewares, $build),
        );
    }

    /** @return View|Page<View>|null */
    public function run(Caller $caller, Arguments $arguments): View|Page|null
    {
        return ($this->action)($caller, ...$arguments->all());
    }

    /** @param View|Page<View>|null $shown */
    public function response(Request $request, View|Page|null $shown): OutgoingResponse
    {
        if ($shown === null) {
            return new OutgoingResponse(204);
        }

        $headers = ['Content-Type' => 'application/json'];

        if ($this->route->etag !== null) {
            $headers['ETag'] = self::version($shown, $this->route->etag);
        }

        if ($this->route->status === 201) {
            $headers['Location'] = $shown instanceof NewSession
                ? NewSession::LOCATION
                : $request->path . '/' . rawurlencode(self::id($shown));
        }

        return new OutgoingResponse($this->route->status, Json::write($shown), $headers);
    }

    private static function version(object $view, string $field): string
    {
        $version = get_object_vars($view)[$field] ?? null;

        return is_int($version) ? "\"{$version}\"" : throw new LogicException("\${$field} is not checked (E11).");
    }

    private static function id(object $view): string
    {
        $id = get_object_vars($view)['id'] ?? null;

        return $id instanceof Identifier ? $id->value : throw new LogicException('The id is not checked (E11).');
    }
}
