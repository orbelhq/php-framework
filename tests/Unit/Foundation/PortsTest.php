<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use LogicException;
use Orbel\Foundation\Application;
use Orbel\Foundation\Ports;
use Orbel\Foundation\WorkerRunner;
use Orbel\Http\Precondition;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\Lending\FindBorrower;
use Orbel\Tests\Fixtures\Lending\LoanController;
use Orbel\Tests\Fixtures\Lending\LoanGuard;
use Orbel\Tests\Fixtures\Lending\Loans;
use Orbel\Tests\Fixtures\Lending\OneLoan;
use Orbel\Tests\Fixtures\OptionalLog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

/**
 * An interface that a domain names and that nothing implements, found before a request.
 */
final class PortsTest extends TestCase
{
    /**
     * @param class-string $class
     */
    #[DataProvider('lacking')]
    public function testAnInterfaceWithoutAServiceIsNamedWithTheClassThatNeedsIt(Application $app, string $class): void
    {
        $this->expectExceptionObject(new LogicException(sprintf(
            '%s needs %s, which has no service: set one with $app->services() in bootstrap/.',
            ...[$class, Loans::class],
        )));

        new Ports($app)->check();
    }

    /**
     * @return iterable<string, array{Application, class-string}>
     */
    public static function lacking(): iterable
    {
        $find = static fn(FindBorrower $find): null => null;
        $guarded = Route::get('/loans', static fn(): null => null)->use(LoanGuard::class);
        $show = Route::get('/loans/{id:int}', [LoanController::class, 'show']);

        yield 'a controller' => [Api::of([$show]), FindBorrower::class];

        yield 'a handler' => [Api::of([Route::get('/loans', $find)]), FindBorrower::class];

        yield 'a middleware of a route' => [Api::of([$guarded]), LoanGuard::class];

        yield 'a middleware of the API' => [Api::with()->use(LoanGuard::class), LoanGuard::class];

        yield 'a function' => [
            Api::of([Route::get('/loans', static fn(OptionalLog $log): null => null)])->services([
                OptionalLog::class => static fn(LoanGuard $guard): OptionalLog => new OptionalLog(),
            ]),
            LoanGuard::class,
        ];
    }

    /**
     * @param class-string|object $loans
     */
    #[DataProvider('adapters')]
    public function testTheServiceOfAnInterfaceIsAClassAnObjectOrAFunction(string|object $loans): void
    {
        $app = Api::of([Route::get('/loans/{id:int}', [LoanController::class, 'show'])]);
        $app->services([Loans::class => $loans]);

        new Ports($app)->check();

        new TestClient($app)->get('/loans/7')->assertOk()->assertJsonPath('data.borrower', 'The borrower of 7');
    }

    /**
     * @return iterable<string, array{class-string|object}>
     */
    public static function adapters(): iterable
    {
        yield 'a class' => [OneLoan::class];

        yield 'an object' => [new OneLoan()];

        yield 'a function' => [static fn(): OneLoan => new OneLoan()];
    }

    public function testWhatTheRequestGivesNeedsNoService(): void
    {
        $handler = static fn(ServerRequestInterface $request, Precondition $condition, OptionalLog $log): null => null;
        $app = Api::of([Route::put('/loans', $handler)]);

        new Ports($app)->check();

        new TestClient($app)->get('/health')->assertOk();
    }

    #[RunInSeparateProcess]
    public function testAWorkerDoesNotStartWithoutAService(): void
    {
        $app = Api::of([Route::get('/loans/{id:int}', [LoanController::class, 'show'])]);
        $this->expectException(LogicException::class);

        new WorkerRunner($app)->serve(static fn(): never => self::fail('It started.'), static fn(): null => null);
    }
}
