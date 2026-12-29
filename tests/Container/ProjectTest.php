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

    public function testStartsWithoutAnyDomain(): void
    {
        $root = sys_get_temp_dir() . '/orbel-' . bin2hex(random_bytes(8));
        mkdir("{$root}/src", recursive: true);

        self::assertSame([], new Project($root)->routes());
    }

    public function testRefusesAFolderThatIsNotAProject(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(L23)');

        new Project(__DIR__)->routes();
    }
}
