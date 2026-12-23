<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Log;

use LogicException;
use Orbel\Codec\Json;
use Orbel\Http\ProblemDetails;
use Orbel\Log\ThrowableContext;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ThrowableContextTest extends TestCase
{
    public function testItTellsTheClassTheMessageAndThePlace(): void
    {
        $error = new RuntimeException('Disk is full');
        $context = ThrowableContext::of($error);

        self::assertSame(['class', 'message', 'at', 'trace'], array_keys($context));
        self::assertSame(RuntimeException::class, $context['class']);
        self::assertSame('Disk is full', $context['message']);
        self::assertSame(__FILE__ . ':' . $error->getLine(), $context['at']);
    }

    public function testItTellsEachCauseTheClosestFirst(): void
    {
        $root = new LogicException('No route to host');
        $cause = new RuntimeException('Connection lost', 0, $root);
        $context = ThrowableContext::of(new RuntimeException('Order not saved', 0, $cause));

        self::assertSame(
            [
                'RuntimeException: Connection lost at ' . __FILE__ . ':' . $cause->getLine(),
                'LogicException: No route to host at ' . __FILE__ . ':' . $root->getLine(),
            ],
            $context['previous'] ?? null,
        );
    }

    public function testTheTraceNamesTheCallsWithoutTheirArguments(): void
    {
        $line = __LINE__ + 1;
        $error = self::signIn('s3cret');

        self::assertSame(
            sprintf('%s:%d %s::signIn', __FILE__, $line, self::class),
            ThrowableContext::trace($error)[0] ?? null,
        );
        self::assertStringNotContainsString('s3cret', Json::encode(ThrowableContext::of($error)));
        self::assertStringNotContainsString(
            's3cret',
            (string) ProblemDetails::fromThrowable($error, true)->getBody(),
        );
    }

    public function testACallOfPhpItselfHasNoFile(): void
    {
        $errors = array_map(static fn(int $code): RuntimeException => new RuntimeException('Failed', $code), [1]);

        self::assertStringStartsWith('[internal]:0 ', ThrowableContext::trace($errors[0])[0] ?? '');
    }

    public function testALongTraceIsCutAndTellsHowManyCallsAreLeft(): void
    {
        $error = self::recurse(200);
        $trace = ThrowableContext::trace($error);

        self::assertCount(51, $trace);
        self::assertSame(sprintf('%d more calls', count($error->getTrace()) - 50), $trace[50]);
    }

    public function testATraceAtTheLimitIsWhole(): void
    {
        $depth = count(self::recurse(0)->getTrace());
        $trace = ThrowableContext::trace(self::recurse(50 - $depth));

        self::assertCount(50, $trace);
        self::assertStringNotContainsString('more calls', $trace[49]);
    }

    private static function recurse(int $times): RuntimeException
    {
        return $times === 0 ? new RuntimeException('Too deep') : self::recurse($times - 1);
    }

    private static function signIn(string $password): RuntimeException
    {
        return new RuntimeException(sprintf('A password of %d characters is refused', strlen($password)));
    }
}
