<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use LogicException;
use Orbel\Action\Caller;
use Orbel\Action\Page;
use Orbel\Action\View;
use Orbel\Domain\Identifier;
use Orbel\Http\Json;
use Orbel\Http\Request;
use Orbel\Http\Response;

/** @internal */
final readonly class Endpoint
{
    /** @param Closure(mixed...): (View|Page<View>|null) $action */
    private function __construct(
        public Route $route,
        private ArgumentResolver $input,
        private Closure $action,
        public ?self $otherwise = null,
    ) {}

    /** @param Closure(class-string): object $build gives the action of a route */
    public static function of(Route $route, Closure $build): self
    {
        $call = ActionMethod::of($route->action, $route->actionMethod);
        RouteCheck::check($route, $call);
        $waiting = $route->feature?->otherwise();

        return self::calling($route, $call, $build, $waiting === null ? null : self::calling($route, $waiting, $build));
    }

    /** @param Closure(class-string): object $build */
    private static function calling(Route $route, ActionMethod $call, Closure $build, ?self $otherwise = null): self
    {
        return new self($route, ArgumentResolver::of($route, $call), $call->on($build($call->action)), $otherwise);
    }

    /**
     * @param list<string> $values the ones of the address
     * @return Closure(): Response
     */
    public function prepare(Request $request, array $values, Caller $caller): Closure
    {
        $arguments = $this->input->read($request, $values);

        return fn(): Response => $this->response($request, ($this->action)($caller, ...$arguments));
    }

    /** @param View|Page<View>|null $shown */
    private function response(Request $request, View|Page|null $shown): Response
    {
        if ($shown === null) {
            return new Response(204);
        }

        $headers = ['Content-Type' => 'application/json'];

        if ($this->route->etag !== null) {
            $headers['ETag'] = self::version($shown, $this->route->etag);
        }

        if ($this->route->status === 201) {
            $headers['Location'] = $request->path . '/' . rawurlencode(self::id($shown));
        }

        return new Response($this->route->status, Json::write($shown), $headers);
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
