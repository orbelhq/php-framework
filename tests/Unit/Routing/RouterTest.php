<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use InvalidArgumentException;
use LogicException;
use Nyholm\Psr7\ServerRequest;
use Orbel\Container\Container;
use Orbel\Http\Deprecation;
use Orbel\Http\HttpException;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private const array PATHS = [
        '/books', '/books/new', '/books/{id:int}', '/books/{id:int}/pages/{key:uuid}', '/shops/{slug}/books', '/a.b~c',
    ];

    #[TestWith(['/books', '/books'])]
    #[TestWith(['/books/', '/books'])]
    #[TestWith(['/books/new', '/books/new'])]
    #[TestWith(['/books/7', '/books/{id:int}'])]
    #[TestWith(['/books/7/pages/0b0e7c1e-52b1-4a50-9d0e-0C5D5C9F0A01', '/books/{id:int}/pages/{key:uuid}'])]
    #[TestWith(['/shops/a%20b/books', '/shops/{slug}/books'])]
    #[TestWith(['/shops/caf%C3%A9/books', '/shops/{slug}/books'])]
    #[TestWith(['/%62ooks', '/books'])]
    #[TestWith(['/a.b~c', '/a.b~c'])]
    #[TestWith(['/', null])]
    #[TestWith(['/books//', null])]
    #[TestWith(['/Books', null])]
    #[TestWith(['/books/007', null])]
    #[TestWith(['/books/-1', null])]
    #[TestWith(['/books/99999999999999999999', null])]
    #[TestWith(['/books/7/pages/1', null])]
    #[TestWith(['/shops/a%2Fb/books', null])]
    #[TestWith(['/shops/%2E%2E/books', null])]
    #[TestWith(['/shops/a%5Cb/books', null])]
    #[TestWith(['/shops/a%00b/books', null])]
    #[TestWith(['/shops/%FF/books', null])]
    public function testAPathFindsItsRoute(string $path, ?string $route): void
    {
        self::assertSame($route, self::found(self::router(self::PATHS), $path));
    }

    public function testALiteralWinsAndAParameterTakesTheRest(): void
    {
        $router = self::router(['/a/{slug}/x', '/a/b/y']);

        self::assertSame('/a/{slug}/x', self::found($router, '/a/b/x'));
        self::assertSame('/a/b/y', self::found($router, '/a/b/y'));
        self::assertNull(self::found($router, '/a/c/y'));
    }

    public function testTheVersionOfTheHeaderOnlyCompletesAPathWithoutOne(): void
    {
        $router = self::router([]);
        $router->add([Route::get('/books', static fn(): array => [])], 1);
        $router->add([Route::get('/status', static fn(): array => [])]);

        foreach (['1', 'v1'] as $version) {
            self::assertSame('/v1/books', self::found($router, '/books', $version));
            self::assertSame('/status', self::found($router, '/status', $version));
        }

        self::assertNull(self::found($router, '/books'));
        self::assertNull(self::found($router, '/books', '2'));
        self::assertNull(self::found($router, '/books', '1/../2'));
    }

    /**
     * @param list<string> $paths
     */
    #[TestWith([['/a', '/a'], 'The route GET /a: It is declared twice.'])]
    #[TestWith([['/a', '/a/'], 'The route GET /a/: The part "" of a path is neither a text such as users nor '])]
    #[TestWith([['/a b'], 'The route GET /a b: The part "a b" of a path is neither'])]
    #[TestWith([['/..'], 'The route GET /..: The part ".." of a path is neither'])]
    #[TestWith([['/{id:float}'], 'The route GET /{id:float}: The part "{id:float}" of a path is neither'])]
    #[TestWith([['/a/{id}', '/a/{slug}/b'], 'The parameter slug (text) is id (text) in another path: write them'])]
    #[TestWith([['/a/{id}', '/a/{id:int}/b'], 'The parameter id (int) is id (text) in another path: write them'])]
    public function testAPathThatCannotWorkStopsTheStart(array $paths, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        self::router($paths);
    }

    public function testAVersionIsDeclaredOnceThenDeprecated(): void
    {
        $router = self::router([]);
        $router->declare(1);

        self::assertNull($router->deprecation(1));
        self::assertNull($router->deprecation(null));
        $router->deprecate(1, new Deprecation('2027-01-01', null));
        self::assertNotNull($router->deprecation(1));
        $this->expectExceptionObject(new LogicException('The version 1 is declared twice, or is not from 1.'));
        $router->declare(1);
    }

    public function testAVersionStartsFromOne(): void
    {
        $this->expectExceptionObject(new LogicException('The version 0 is declared twice, or is not from 1.'));

        self::router([])->declare(0);
    }

    public function testAnUnknownVersionIsNotDeprecated(): void
    {
        $this->expectExceptionObject(new LogicException(
            'Version 3 is not open: write ->versions(3) before what names it.',
        ));

        self::router([])->deprecate(3, new Deprecation('2027-01-01', null));
    }

    /**
     * @param list<string> $paths
     */
    private static function router(array $paths): Router
    {
        $router = new Router(new Container());
        $router->add(array_map(static fn(string $path): Route => Route::get($path, static fn(): array => []), $paths));

        return $router;
    }

    private static function found(Router $router, string $path, string $version = ''): ?string
    {
        $request = new ServerRequest('GET', 'http://localhost' . $path, ['Accept-Version' => $version]);

        try {
            return $router->match($request)->endpoint('GET')?->route->path;
        } catch (HttpException $error) {
            self::assertSame(404, $error->status);

            return null;
        }
    }
}
