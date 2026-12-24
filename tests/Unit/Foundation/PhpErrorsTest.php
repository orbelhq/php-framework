<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use Closure;
use ErrorException;
use Orbel\Foundation\OpenRequest;
use Orbel\Foundation\PhpErrors;
use Orbel\Tests\Fixtures\CollectingLogger;
use Override;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * PHPUnit reports few levels of error: each test reports them all, as a server does.
 */
final class PhpErrorsTest extends TestCase
{
    private int $level;

    #[Override]
    protected function setUp(): void
    {
        $this->level = error_reporting(E_ALL);
    }

    #[Override]
    protected function tearDown(): void
    {
        error_reporting($this->level);
    }

    public function testAWarningIsAnErrorException(): void
    {
        $this->expectExceptionObject(new ErrorException('Undefined array key "name"', 0, E_USER_WARNING));

        self::errors(new CollectingLogger())->during(
            static fn(): bool => trigger_error('Undefined array key "name"', E_USER_WARNING),
        );
    }

    public function testADeprecationIsLoggedAndTheWorkGoesOn(): void
    {
        $log = new CollectingLogger();
        $line = __LINE__ + 2;
        $result = self::errors($log)->during(static function (): string {
            trigger_error('Passing null is deprecated', E_USER_DEPRECATED);

            return 'done';
        });

        self::assertSame('done', $result);
        self::assertSame(['notice Deprecated: {message} in {file}:{line}'], $log->lines);
        $context = ['message' => 'Passing null is deprecated', 'file' => __FILE__, 'line' => $line];
        self::assertSame([$context], $log->contexts);
    }

    public function testAnErrorThatErrorReportingLeavesOutStaysSilent(): void
    {
        error_reporting(E_ALL & ~E_USER_NOTICE);

        $log = new CollectingLogger();
        $result = self::errors($log)->during(static function (): string {
            trigger_error('Ignored', E_USER_NOTICE);

            return 'done';
        });

        self::assertSame('done', $result);
        self::assertSame([], $log->lines);
    }

    public function testThePreviousHandlerIsPutBack(): void
    {
        [$previous, $current] = self::handlersAround(static fn(): int => 1);

        self::assertSame($previous, $current);
    }

    public function testAFatalErrorIsLoggedAndAnswered(): void
    {
        $log = new CollectingLogger();
        $answered = 0;
        $error = ['type' => E_ERROR, 'message' => 'Allowed memory size exhausted', 'file' => '/app/a.php', 'line' => 3];

        self::errors($log)->stopped($error, new OpenRequest(), static function () use (&$answered): void {
            ++$answered;
        });

        $context = ['message' => 'Allowed memory size exhausted', 'file' => '/app/a.php', 'line' => 3];
        $logged = [['critical PHP stopped: {message} in {file}:{line}'], [$context]];
        self::assertSame([1, ...$logged], [$answered, $log->lines, $log->contexts]);
    }

    public function testAnExitDuringARequestIsLoggedAndAnswered(): void
    {
        $log = new CollectingLogger();
        $open = new OpenRequest();
        $answered = 0;
        $answer = static function () use (&$answered): void {
            ++$answered;
        };
        $open->during(static fn() => self::errors($log)->stopped(null, $open, $answer));

        self::assertSame([1, false], [$answered, $open->isOpen]);
        self::assertSame(
            ['critical The code called exit() before the answer: return a response instead.'],
            $log->lines,
        );
    }

    public function testAnEndWithoutAFatalErrorIsNotAnswered(): void
    {
        $log = new CollectingLogger();
        $errors = self::errors($log);
        $answer = static fn(): never => self::fail('Only a request without an answer gets one.');

        $warning = ['type' => E_WARNING, 'message' => 'A warning', 'file' => '/app/a.php', 'line' => 3];
        $served = new OpenRequest();
        $served->during(static fn(): null => null);

        $errors->stopped(null, $served, $answer);
        $errors->stopped($warning, new OpenRequest(), $answer);

        self::assertSame([], $log->lines);
    }

    public function testAHandlerThatTheWorkLeftIsTakenOffWithItsOwn(): void
    {
        [$previous, $current] = self::handlersAround(static fn(): mixed => set_error_handler(static fn() => true));

        self::assertSame($previous, $current);
    }

    public function testADeprecationIsHandledHereAndAnErrorLeftOutByPhp(): void
    {
        $errors = self::errors(new CollectingLogger());
        error_clear_last();

        $errors->during(static fn(): bool => trigger_error('Old call', E_USER_DEPRECATED));
        self::assertNull(error_get_last());

        error_reporting(E_ALL & ~E_USER_WARNING);
        $errors->during(static fn(): bool => trigger_error('Left to PHP', E_USER_WARNING));
        self::assertSame('Left to PHP', error_get_last()['message'] ?? null);
    }

    public function testWithoutALoggerADeprecationAndAFatalErrorAreDropped(): void
    {
        $errors = new PhpErrors(static fn(): null => null);
        $answered = 0;
        $error = ['type' => E_USER_ERROR, 'message' => 'Stopped', 'file' => '/app/a.php', 'line' => 3];

        $result = $errors->during(static fn(): bool => trigger_error('Old call', E_USER_DEPRECATED));
        $errors->stopped($error, new OpenRequest(), static function () use (&$answered): void {
            ++$answered;
        });

        self::assertSame([true, 1], [$result, $answered]);
    }

    #[RunInSeparateProcess]
    public function testNoErrorIsShown(): void
    {
        PhpErrors::hidden();

        self::assertSame('0', ini_get('display_errors'));
    }

    /**
     * @param Closure(): mixed $work
     *
     * @return array{Closure, mixed} the handler before the work, and the one after
     */
    private static function handlersAround(Closure $work): array
    {
        $previous = static fn(): bool => true;
        set_error_handler($previous);

        try {
            self::errors(new CollectingLogger())->during($work);
            $current = set_error_handler(null);
            restore_error_handler();
        } finally {
            restore_error_handler();
        }

        return [$previous, $current];
    }

    private static function errors(CollectingLogger $log): PhpErrors
    {
        return new PhpErrors(static fn(): CollectingLogger => $log);
    }
}
