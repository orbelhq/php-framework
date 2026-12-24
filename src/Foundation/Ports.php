<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Container\Container;
use Orbel\Routing\Endpoint;

/**
 * The interfaces that the classes behind the routes name in their constructors, such as the port of a domain: each one
 * needs a service. It reads the types and builds nothing, so a server that is down never fails it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Ports
{
    private readonly Container $container;

    /** @var array<string, true> the services already followed */
    private array $seen = [];

    public function __construct(private readonly Application $app)
    {
        $this->container = $app->container;
    }

    /**
     * @throws LogicException when an interface has no service: the route that needs it would answer `500`
     */
    public function check(): void
    {
        $this->follow(array_filter($this->app->middlewares, is_string(...)));

        foreach ($this->app->router->endpoints as $endpoint) {
            $this->follow(self::services($endpoint));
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
     * @param array<string> $services
     */
    private function follow(array $services): void
    {
        foreach ($services as $service) {
            if (!isset($this->seen[$service])) {
                $this->seen[$service] = true;
                $this->follow($this->needsOf($service));
            }
        }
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
