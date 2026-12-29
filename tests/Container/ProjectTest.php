<?php

declare(strict_types=1);

namespace Orbel\Tests\Container;

use LogicException;
use Orbel\Container\Project;
use Orbel\Routing\Route;
use PHPUnit\Framework\TestCase;

final class ProjectTest extends TestCase
{
    public function testReadsTheRoutesOfEachDomain(): void
    {
        $paths = array_map(
            static fn(Route $route): string => $route->path,
            new Project(__DIR__ . '/../Witness')->routes(),
        );

        self::assertContains('/v1/countries/{countryCode}', $paths);
        self::assertContains('/v1/visits', $paths);
    }

    public function testRefusesAFolderWithoutRoutes(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(E1)');

        new Project(__DIR__)->routes();
    }
}
