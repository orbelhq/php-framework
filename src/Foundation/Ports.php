<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Container\Container;
use Orbel\Routing\Endpoint;

/**
 * The interfaces that the classes behind the routes name in their constructors, such as the port of a domain: each one
 * needs a service. The container and the API are none, and nothing may name them. It reads the types and builds
 * nothing, so a server that is down never fails it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Ports
{
    /** @var array<string, true> the services already followed */
    private array $seen = [];

    public function __construct(private readonly Application $app, private readonly Container $container) {}

    /**
     * @throws LogicException when an interface has no service, or when a class or a handler names the container or the
     *     API: the route that needs it would answer `500`
     */
    public function check(): void
    {
        $this->follow('The API', array_filter($this->app->middlewares, is_string(...)));

        foreach ($this->app->router->endpoints as $endpoint) {
            $this->follow($endpoint->route->method . ' ' . $endpoint->route->path, self::services($endpoint));
        }
    }

    /**
     * @return list<string> the middlewares of the route, its controller and what its handler names
     */
    private static function services(Endpoint $endpoint): array
    {
        return [...array_filter($endpoint->route->middlewares, is_string(...)), ...$endpoint->action->services];
    }

    /**
     * @param string $from the class or the route that needs them
     * @param array<string> $services
     */
    private function follow(string $from, array $services): void
    {
        self::refuseInternals($from, $services);

        foreach ($services as $service) {
            if (!isset($this->seen[$service])) {
                $this->seen[$service] = true;
                $this->follow($service, $this->needsOf($service));
            }
        }
    }

    /**
     * @param array<string> $services
     */
    private static function refuseInternals(string $from, array $services): void
    {
        $internal = array_find($services, self::isInternal(...));

        if ($internal !== null) {
            throw new LogicException(sprintf(
                '%s needs %s, which is no service: name the services that it uses instead.',
                ...[$from, $internal],
            ));
        }
    }

    private static function isInternal(string $service): bool
    {
        return array_any(Services::INTERNALS, static fn(string $class): bool => is_a($service, $class, true));
    }

    /**
     * @return list<string>
     */
    private function needsOf(string $service): array
    {
        $needs = $this->container->needs($service);
        $missing = array_find($needs, $this->container->lacks(...));

        return $missing === null
            ? $needs
            : throw new LogicException(sprintf(
                '%s needs %s, which has no service: set one with $app->services() in bootstrap/.',
                ...[$service, $missing],
            ));
    }
}
