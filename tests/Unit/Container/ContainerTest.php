<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Container;

use Orbel\Container\Container;
use Orbel\Container\ContainerException;
use Orbel\Container\NotFoundException;
use Orbel\Data\Tables;
use Orbel\Database\Database;
use Orbel\Http\Response;
use Orbel\Tests\Fixtures\OptionalLog;
use Orbel\Tests\Fixtures\RacedSqlite;
use Orbel\Tests\Fixtures\Refuse;
use Orbel\Tests\Fixtures\Shop\Books\BookController;
use Orbel\Tests\Fixtures\Shop\Books\BookService;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

final class ContainerTest extends TestCase
{
    public function testItAutowiresAndSharesServices(): void
    {
        $container = new Container();
        $container->instance(Database::class, new Database(new PDO('sqlite::memory:')));

        $controller = $container->make(BookController::class);

        self::assertSame($controller, $container->get(BookController::class));
        self::assertSame($container->get(BookService::class), $container->get(BookService::class));
    }

    public function testFactoriesWin(): void
    {
        $container = new Container();
        $service = new BookService(new Tables(new Database(new PDO('sqlite::memory:'))));
        $container->factory(BookService::class, static fn(): BookService => $service);

        self::assertSame($service, $container->get(BookService::class));
    }

    public function testAServiceIsAnObjectAClassOrAFunctionOfOtherServices(): void
    {
        $container = new Container();
        $container->set(Database::class, $database = new Database(new PDO('sqlite::memory:')));
        $container->set(LoggerInterface::class, NullLogger::class);
        $container->set(Tables::class, static fn(Database $given): Tables => new Tables($given));

        self::assertSame($database, $container->get(Database::class));
        self::assertSame($container->get(NullLogger::class), $container->get(LoggerInterface::class));
        self::assertSame($container->get(Tables::class), $container->make(Tables::class));
    }

    public function testAClassThatBuildsItselfIsCircular(): void
    {
        $container = new Container();
        $container->set(NullLogger::class, NullLogger::class);

        $this->expectExceptionObject(
            new ContainerException(sprintf('Circular dependency while resolving "%s".', NullLogger::class)),
        );
        $container->get(NullLogger::class);
    }

    public function testARegisteredIdOrAClassIsThere(): void
    {
        $container = new Container();
        $container->factory('one', static fn(): int => 1);

        self::assertSame([true, true], [$container->has('one'), $container->has(OptionalLog::class)]);
        self::assertFalse($container->has('missing.service'));
    }

    public function testUnknownServicesThrowNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        new Container()->get('missing.service');
    }

    public function testInterfacesNeedAFactory(): void
    {
        $this->expectException(ContainerException::class);

        new Container()->get(MiddlewareInterface::class);
    }

    public function testAnOptionalServiceIsLeftOutUntilItIsRegistered(): void
    {
        self::assertNull(new Container()->make(OptionalLog::class)->log);
        self::assertNull(new Container()->make(OptionalLog::class)->handler);

        $container = new Container();
        $container->instance(LoggerInterface::class, $log = new NullLogger());
        self::assertSame($log, $container->make(OptionalLog::class)->log);
    }

    public function testAnAbstractClassNeedsAFactory(): void
    {
        $this->expectExceptionObject(
            new ContainerException('"' . Response::class . '" cannot be instantiated; register a factory for it.'),
        );

        new Container()->get(Response::class);
    }

    public function testMakeRefusesAServiceOfAnotherClass(): void
    {
        $container = new Container();
        $container->factory(BookService::class, static fn(): string => 'not a service');

        $this->expectExceptionObject(
            new ContainerException('Service "' . BookService::class . '" is not an instance of that class.'),
        );
        $container->make(BookService::class);
    }

    public function testCircularDependenciesAreReported(): void
    {
        $container = new Container();
        $container->factory('a', static fn(Container $c): mixed => $c->get('b'));
        $container->factory('b', static fn(Container $c): mixed => $c->get('a'));

        $this->expectExceptionMessage('Circular dependency while resolving "a".');
        $container->get('a');
    }

    public function testAServiceThatFailedCanBeAskedForAgain(): void
    {
        $container = new Container();
        $container->factory('a', static fn(): never => throw new RuntimeException('Not yet'));

        self::assertSame(['Not yet', 'Not yet'], [self::failure($container), self::failure($container)]);
    }

    private static function failure(Container $container): string
    {
        try {
            $container->get('a');
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }

        return 'no error';
    }

    public function testAParameterThatNoOneCanGiveIsNamed(): void
    {
        $container = new Container();
        $container->factory(Refuse::class, static fn(): Refuse => new Refuse(401));
        self::assertInstanceOf(Refuse::class, $container->make(Refuse::class));

        $this->expectExceptionObject(new ContainerException(
            'Cannot resolve parameter $row of Orbel\Tests\Fixtures\RacedSqlite; register a factory for it.',
        ));

        $container->make(RacedSqlite::class);
    }
}
