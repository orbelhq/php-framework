<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi;

use Closure;
use Orbel\Http\OpenApi\Document;
use Orbel\Http\OpenApi\Service;
use Orbel\Routing\RouteCollector;

/** The document of a few routes. */
final class WrittenDocument
{
    /** @param Closure(): mixed $routes */
    public static function of(Closure $routes, bool $acceptsIdempotencyKeys = true): WrittenJson
    {
        $service = new Service('shop', '1.4.0', 600, 20, $acceptsIdempotencyKeys);

        return WrittenJson::read(Document::of(RouteCollector::in($routes, 'The test')->routes, $service));
    }
}
