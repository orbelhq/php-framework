<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use LogicException;
use Orbel\Observability\Log;
use Orbel\Observability\Logging\Logger;
use Orbel\Observability\Logging\Output;
use Orbel\Testing\LogsOnFailure;
use Orbel\Testing\TestLogs;
use Override;
use PHPUnit\Event\Code\ClassMethod;
use PHPUnit\Event\Code\Phpt;
use PHPUnit\Event\Code\Throwable;
use PHPUnit\Event\Event;
use PHPUnit\Event\Telemetry\Info;
use PHPUnit\Event\Test\AfterLastTestMethodErrored;
use PHPUnit\Event\Test\AfterLastTestMethodFailed;
use PHPUnit\Event\Test\BeforeFirstTestMethodErrored;
use PHPUnit\Event\Test\BeforeFirstTestMethodFailed;
use PHPUnit\Event\Test\Errored;
use PHPUnit\Event\Test\Failed;
use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\Passed;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestSuite\Finished as SuiteFinished;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use ReflectionClass;

final class LogsOnFailureTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        Log::start(new Logger(Output::standard()));
    }

    public function testShowsAllTheLinesOfTheRealTestsThatFailAndOfNoOther(): void
    {
        $expected = [
            'Orders::testPays', 'order.refused', 'order.closed',
            'Orders::testCounts', 'order.counted', 'order.closed',
        ];

        self::assertSame($expected, self::shownBy('Orders'));
    }

    public function testShowsTheLinesOfEachRealTestThatFailsInItsSetUp(): void
    {
        $expected = ['Stocks::testAdds', 'stock.lost', 'Stocks::testRemoves', 'stock.lost'];

        self::assertSame($expected, self::shownBy('Stocks'));
    }

    public function testShowsTheLinesOfARealClassThatFailsAfterItsTests(): void
    {
        self::assertSame(['Shelves::tearDownAfterClass', 'shelf.kept'], self::shownBy('Shelves'));
    }

    /** @param class-string<Event> $failure */
    #[DataProvider('failures')]
    public function testShowsTheLinesOfEachFailureOnce(string $failure): void
    {
        $this->expectOutputRegex('/\A\n.*\nNo more stock\n\{.*"order\.refused".*\}\n\z/');

        self::replay([self::failure($failure), self::moment(SuiteFinished::class), self::failure(Errored::class)]);
    }

    /** @return iterable<string, array{class-string<Event>}> */
    public static function failures(): iterable
    {
        yield 'an assertion that is wrong' => [Failed::class];
        yield 'an error' => [Errored::class];
        yield 'an assertion that is wrong in setUpBeforeClass' => [BeforeFirstTestMethodFailed::class];
        yield 'an error in setUpBeforeClass' => [BeforeFirstTestMethodErrored::class];
        yield 'an assertion that is wrong in tearDownAfterClass' => [AfterLastTestMethodFailed::class];
        yield 'an error in tearDownAfterClass' => [AfterLastTestMethodErrored::class];
    }

    public function testShowsTheLinesOfATestThatNeverFinishes(): void
    {
        $this->expectOutputRegex('/"order\.refused"/');

        $start = self::moment(PreparationStarted::class);

        self::replay([$start, self::failure(Errored::class), $start]);
    }

    public function testForgetsTheLinesOfATestThatSucceeds(): void
    {
        $this->expectOutputString('');

        $finish = self::moment(Finished::class);

        self::replay([self::moment(Passed::class), $finish, self::failure(Errored::class), $finish]);
    }

    public function testForgetsTheLinesOfATestThatItsSetUpSkips(): void
    {
        $this->expectOutputString('');
        $start = self::moment(PreparationStarted::class);

        self::replay([$start, $start, self::failure(Errored::class), $start]);
    }

    public function testKeepsNothingAfterTheLastTest(): void
    {
        self::replay([]);

        self::assertSame('error', TestLogs::level());
    }

    public function testReceivesTheEventsOfPhpunit(): void
    {
        $logs = new LogsOnFailure();
        $facade = $this->createMock(Facade::class);
        $facade->expects($this->once())->method('registerTracer')->with($logs);
        $configuration = new ReflectionClass(Configuration::class)->newInstanceWithoutConstructor();

        $logs->bootstrap($configuration, $facade, ParameterCollection::fromArray([]));

        $logs->trace(self::moment(ExecutionFinished::class));
    }

    /** @param list<Event> $events */
    private static function replay(array $events): void
    {
        $logs = new LogsOnFailure();
        Log::info('order.refused', 'Order refused');

        foreach ([...$events, self::moment(ExecutionFinished::class)] as $event) {
            $logs->trace($event);
        }
    }

    /**
     * PHPUnit alone builds its events, and lends no way to play one.
     *
     * @param class-string<Event> $class
     */
    private static function moment(string $class): Event
    {
        return new ReflectionClass($class)->newInstanceWithoutConstructor();
    }

    /** @param class-string<Event> $class */
    private static function failure(string $class): Event
    {
        $moment = new ReflectionClass(Info::class)->newInstanceWithoutConstructor();
        $test = new ReflectionClass(Phpt::class)->newInstance('orders.phpt');
        $method = new ReflectionClass(ClassMethod::class)->newInstance(self::class, 'setUpBeforeClass');
        $error = new ReflectionClass(Throwable::class)
            ->newInstance(LogicException::class, 'No more stock', '', '', null, false);

        return new ReflectionClass($class)->newInstance(...match ($class) {
            Errored::class => [$moment, $test, $error],
            Failed::class => [$moment, $test, $error, null],
            default => [$moment, self::class, $method, $error],
        });
    }

    /** @return list<string> the failures and the events of the lines, in their order */
    private static function shownBy(string $class): array
    {
        $options = ['--no-configuration', '--do-not-record-test-run-history', '--bootstrap', 'vendor/autoload.php'];
        $extension = ['--extension', LogsOnFailure::class];
        $process = proc_open(
            [PHP_BINARY, 'vendor/bin/phpunit', ...$options, ...$extension, __DIR__ . "/Failing/{$class}.php"],
            [1 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__, 2),
        );
        self::assertIsResource($process);
        $output = $pipes[1] ?? null;
        self::assertIsResource($output);
        $pattern = '/^[A-Z].* \(.*\\\\\K\w+::\w+(?=\)$)|"event\.name":"\K[\w.]+/m';
        preg_match_all($pattern, (string) stream_get_contents($output), $found);

        return $found[0];
    }
}
