<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Closure;
use LogicException;
use Orbel\Http\Server\ArgumentResolver;
use Orbel\Routing\ActionMethod;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\MarkChapter;
use Orbel\Tests\Routing\Library\Mistakes;
use Orbel\Tests\Routing\Library\RemoveBook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ArgumentResolverTest extends TestCase
{
    private const string MARK = '/v1/books/{bookId}/chapters/{chapter}/mark';

    /** @param Closure(): Route $route */
    #[DataProvider('wrongPlaces')]
    public function testRefusesAValueOfTheAddressThatHasNoPlaceOrTwo(Closure $route): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(E2)');

        self::resolver($route);
    }

    /** @return iterable<string, array{Closure(): Route}> */
    public static function wrongPlaces(): iterable
    {
        yield 'a value that no field receives' => [
            static fn(): Route => Route::post('/v1/books/{bookId}/verses/{verse}', MarkChapter::class),
        ];
        yield 'a page' => [
            static fn(): Route => Route::get('/v1/books/{bookId}/{page}', Mistakes::class, 'pageInTheAddress'),
        ];
        yield 'an input with nothing else' => [
            static fn(): Route => Route::get('/v1/books/{bookId}/{chapter}', Mistakes::class, 'onlyTheAddress'),
        ];
        yield 'a limit of a page' => [
            static fn(): Route => Route::get('/v1/books/{bookId}/{limit}', Mistakes::class, 'limitInTheAddress'),
        ];
        yield 'a value that a field receives too' => [
            static fn(): Route => Route::get('/v1/books/{title}', Mistakes::class, 'titleTwice'),
        ];
    }

    /** @param class-string $action */
    #[TestDox('Refuses ->header(\'$name\', \'$field\') on $_dataName')]
    #[TestWith([AddBook::class, 'X-Shop', 'shop'], 'an input without this field')]
    #[TestWith([RemoveBook::class, 'X-Shop', 'shop'], 'an action without input')]
    #[TestWith([MarkChapter::class, 'X-Chapter', 'chapter'], 'a value of the address')]
    #[TestWith([MarkChapter::class, 'chapter', 'note'], 'the name of another field')]
    public function testRefusesAHeaderThatIsConfused(string $action, string $name, string $field): void
    {
        $path = match ($action) {
            AddBook::class => '/v1/books',
            RemoveBook::class => '/v1/books/{bookId}',
            default => self::MARK,
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("->header('{$name}', '{$field}')");

        self::resolver(static fn(): Route => Route::post($path, $action)->header($name, $field));
    }

    public function testRefusesAHeaderForTwoFields(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('another field already has the name X-Shelf (E6)');

        self::resolver(static fn(): Route => Route::post('/v1/books', AddBook::class)
            ->header('X-Shelf', 'shelf')
            ->header('X-Shelf', 'title'));
    }

    /** @param Closure(): Route $route */
    private static function resolver(Closure $route): void
    {
        $added = RouteCollector::in($route, 'The test')->routes[0] ?? self::fail();
        ArgumentResolver::of($added, ActionMethod::of($added->action, $added->actionMethod));
    }
}
