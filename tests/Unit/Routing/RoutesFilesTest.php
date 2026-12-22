<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Container\Container;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Routing\Route;
use Orbel\Routing\RoutesFiles;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\TestCase;

final class RoutesFilesTest extends TestCase
{
    private string $routes;

    #[Override]
    protected function setUp(): void
    {
        $this->routes = sys_get_temp_dir() . '/orbel-routes-' . bin2hex(random_bytes(4));
        Folders::create($this->routes, Folders::PRIVATE_FOLDER);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->routes);
    }

    public function testAVersionIsItsFileThenTheFilesOfItsFolderByName(): void
    {
        $this->writeEmpty(['v1.php', 'v1/users.php', 'v1/orders.php', 'v10/notes.php', 'v2.php', 'v3/notes.php']);
        Folders::create($this->routes . '/v3.php', Folders::PRIVATE_FOLDER);

        self::assertSame(
            [
                1 => [$this->routes . '/v1.php', $this->routes . '/v1/orders.php', $this->routes . '/v1/users.php'],
                2 => [$this->routes . '/v2.php'],
                3 => [$this->routes . '/v3/notes.php'],
                10 => [$this->routes . '/v10/notes.php'],
            ],
            RoutesFiles::in($this->routes),
        );
    }

    public function testOnlyTheFilesAndFoldersNamedAfterAVersionCount(): void
    {
        $this->writeEmpty(['v1-draft.php', 'v02/users.php', 'v3/notes.txt', 'v4/old/users.php', 'v5', 'vv1.php']);
        $this->writeEmpty(['users.php']);
        Folders::create($this->routes . '/v6', Folders::PRIVATE_FOLDER);
        Folders::create($this->routes . '/v7/users.php', Folders::PRIVATE_FOLDER);

        self::assertSame([], RoutesFiles::in($this->routes));
    }

    public function testTheApplicationServesTheRoutesOfEachFileUnderItsVersion(): void
    {
        $this->write([
            'v1.php' => "\$router->get('/ping', static fn(): array => []);",
            'v1/users.php' => "\$router->get('/users', static fn(): array => []);",
        ]);
        $app = new Application(new Container());
        $app->loadRoutes($this->routes);

        self::assertSame(
            ['/v1/ping', '/v1/users'],
            array_map(static fn(Route $route): string => $route->path, $app->router->routes),
        );
    }

    public function testTheApplicationServesTheDomainsThatTheSingleFileListsInEachVersion(): void
    {
        $domain = "static fn(Router \$router): mixed => \$router->get('/%s', static fn(): array => [])";
        $this->write(['api.php' => sprintf("\$router->version(1, {$domain}, {$domain});", 'users', 'notes')]);
        $app = new Application(new Container());
        $app->loadRoutes($this->routes);

        self::assertSame(
            ['/v1/users', '/v1/notes'],
            array_map(static fn(Route $route): string => $route->path, $app->router->routes),
        );
    }

    /**
     * Writes routes files, each with these statements in its function.
     *
     * @param array<string, string> $files path => statements
     */
    private function write(array $files): void
    {
        foreach ($files as $path => $statements) {
            Folders::create(dirname($this->routes . '/' . $path), Folders::PRIVATE_FOLDER);
            file_put_contents($this->routes . '/' . $path, ProjectFile::routes($statements));
        }
    }

    /**
     * Writes routes files whose function declares no route.
     *
     * @param list<string> $paths
     */
    private function writeEmpty(array $paths): void
    {
        $this->write(array_fill_keys($paths, ''));
    }
}
