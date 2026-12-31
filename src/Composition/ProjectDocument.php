<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Orbel\Config\CoreSettings;
use Orbel\OpenApi\Document;
use Orbel\OpenApi\Service;
use Orbel\Routing\Route;

/**
 * Describes the addresses of a project with OpenAPI (H11).
 *
 * @internal
 */
final readonly class ProjectDocument
{
    /** @param list<Route> $routes */
    public static function of(array $routes, CoreSettings $settings, bool $acceptsIdempotencyKeys): string
    {
        $service = $settings->observation->service();

        return Document::of($routes, new Service(
            $service->name,
            $service->version,
            $settings->requestsPerMinute(),
            $settings->signInsPerIp(),
            $acceptsIdempotencyKeys,
        ));
    }
}
