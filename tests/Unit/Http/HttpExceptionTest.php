<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use InvalidArgumentException;
use LogicException;
use Orbel\Http\HttpException;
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

    public function testHeadersAndExtensionsAreGivenToACopy(): void
    {
        $cause = new LogicException('constraint');
        $error = new HttpException(429, 'Slow down.', $cause);

        $complete = $error->withHeaders(['Retry-After' => '60'])->withExtensions(['limit' => 60]);

        self::assertSame([[], []], [$error->headers, $error->extensions]);
        self::assertSame([['Retry-After' => '60'], ['limit' => 60]], [$complete->headers, $complete->extensions]);
        self::assertSame([429, 'Slow down.'], [$complete->status, $complete->getMessage()]);
        self::assertSame($cause, $complete->getPrevious());
    }

    public function testACopyAddsToWhatTheErrorHasAndItsOwnValuesWin(): void
    {
        $error = new HttpException(429)
            ->withExtensions(['limit' => 60, 'plan' => 'free'])
            ->withHeaders(['Retry-After' => '60', 'X-Plan' => 'free'])
            ->withHeaders(['Retry-After' => '5'])
            ->withExtensions(['limit' => 5]);

        self::assertSame(['Retry-After' => '5', 'X-Plan' => 'free'], $error->headers);
        self::assertSame(['limit' => 5, 'plan' => 'free'], $error->extensions);
    }

    public function testACopyKeepsThePlaceOfTheError(): void
    {
        $error = new HttpException(503);
        $complete = $error
            ->withHeaders(['Retry-After' => '1']);

        self::assertSame([__FILE__, $error->getLine()], [$complete->getFile(), $complete->getLine()]);
    }

    public function testAHeaderIsFoundInAnyLetterCase(): void
    {
        $error = new HttpException(429)->withHeaders(['Retry-After' => '60']);

        self::assertTrue($error->hasHeader('retry-AFTER'));
        self::assertFalse($error->hasHeader('Allow'));
    }

    public function testTheCauseIsReadBackAsThePreviousError(): void
    {
        $cause = new LogicException('constraint');

        self::assertSame($cause, new HttpException(409, 'Conflict.', $cause)->getPrevious());
    }
}
