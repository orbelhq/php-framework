<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use InvalidArgumentException;
use LogicException;
use Orbel\Http\HttpException;
use Orbel\Tests\Fixtures\DeprecatedCalls;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class HttpExceptionTest extends TestCase
{
    public function testAnErrorHasItsStatusAndDetailAndNothingElse(): void
    {
        $error = new HttpException(404, 'No such user.');

        self::assertSame([404, 404, 'No such user.'], [$error->status, $error->getCode(), $error->getMessage()]);
        self::assertSame([[], [], null], [$error->headers, $error->extensions, $error->getPrevious()]);
    }

    public function testTheFirstAndTheLastStatusOfAnErrorAreAccepted(): void
    {
        self::assertSame([400, 599], [new HttpException(400)->status, new HttpException(599)->status]);
    }

    #[TestWith([200])]
    #[TestWith([302])]
    #[TestWith([399])]
    #[TestWith([600])]
    public function testAStatusThatIsNoErrorIsRefused(int $status): void
    {
        $message = sprintf('An HttpException takes a status from 400 to 599: %d given.', $status);

        $this->expectExceptionObject(new InvalidArgumentException($message));

        new HttpException($status);
    }

    public function testHeadersAndExtensionsAreSetBeforeTheThrow(): void
    {
        $error = new HttpException(429)->headers(['Retry-After' => '60'])->extensions(['limit' => 60]);

        self::assertSame(['Retry-After' => '60'], $error->headers);
        self::assertSame(['limit' => 60], $error->extensions);
        self::assertTrue($error->hasHeader('retry-AFTER'));
        self::assertFalse($error->hasHeader('Allow'));
    }

    public function testTheCauseIsReadBackAsThePreviousError(): void
    {
        $cause = new LogicException('constraint');

        self::assertSame($cause, new HttpException(409, 'Conflict.', $cause)->getPrevious());
    }

    public function testTheCauseGivenAfterTheConstructorStillWorksAndSaysWhatReplacesIt(): void
    {
        $cause = new LogicException('constraint');
        $error = new HttpException(409, 'Conflict.');

        $messages = DeprecatedCalls::of(static fn(): HttpException => $error->causedBy($cause));

        self::assertSame($cause, $error->getPrevious());
        self::assertSame([
            'Method Orbel\Http\HttpException::causedBy() is deprecated since 3.3, removed in 4.0: give it to the '
            . "constructor, new HttpException(503, 'Closed.', \$error)",
        ], $messages);
    }
}
