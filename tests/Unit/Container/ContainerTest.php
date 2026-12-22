<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Container;

use Orbel\Container\Container;
use Orbel\Container\ContainerException;
use Orbel\Container\NotFoundException;
use Orbel\Data\Repository;
use Orbel\Tests\Fixtures\OptionalLog;
use Orbel\Tests\Fixtures\UserController;
use Orbel\Tests\Fixtures\UserRepository;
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

        $controller = $container->make(UserController::class);

        self::assertSame($controller, $container->get(UserController::class));
        self::assertSame($container->get(UserRepository::class), $container->get(UserRepository::class));
    }

    public function testFactoriesWin(): void
    {
        $container = new Container();
        $repository = new UserRepository();
        $container->set(UserRepository::class, static fn(): UserRepository => $repository);

        self::assertSame($repository, $container->get(UserRepository::class));
    }

    public function testOnlyARegisteredIdIsBound(): void
    {
        $container = new Container();
        $container->set('factory', static fn(): int => 1);
        $container->instance('nothing', null);
        $container->get(UserRepository::class);

        self::assertSame([true, true], [$container->bound('factory'), $container->bound('nothing')]);
        self::assertFalse($container->bound(UserRepository::class));
        self::assertTrue($container->has(UserRepository::class));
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
            new ContainerException('"' . Repository::class . '" cannot be instantiated; register a factory for it.'),
        );

        new Container()->get(Repository::class);
    }

    public function testMakeRefusesAServiceOfAnotherClass(): void
    {
        $container = new Container();
        $container->set(UserRepository::class, static fn(): string => 'not a repository');

        $this->expectExceptionObject(
            new ContainerException('Service "' . UserRepository::class . '" is not an instance of that class.'),
        );
        $container->make(UserRepository::class);
    }

    public function testCircularDependenciesAreReported(): void
    {
        $container = new Container();
        $container->set('a', static fn(Container $c): mixed => $c->get('b'));
        $container->set('b', static fn(Container $c): mixed => $c->get('a'));

        $this->expectExceptionMessage('Circular dependency while resolving "a".');
        $container->get('a');
    }

    public function testAServiceThatFailedCanBeAskedForAgain(): void
    {
        $container = new Container();
        $container->set('a', static fn(): never => throw new RuntimeException('Not yet'));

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
}
