<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use LogicException;
use Orbel\Http\HttpException;
use PHPUnit\Framework\TestCase;

final class HttpExceptionTest extends TestCase
{
    public function testAnErrorHasItsStatusAndDetailAndNothingElse(): void
    {
        $error = new HttpException(404, 'No such user.');

        self::assertSame([404, 404, 'No such user.'], [$error->status, $error->getCode(), $error->getMessage()]);
        self::assertSame([[], [], null], [$error->headers, $error->extensions, $error->getPrevious()]);
    }

    public function testHeadersAndExtensionsAreSetBeforeTheThrow(): void
    {
        $error = new HttpException(429)->headers(['Retry-After' => '60'])->extensions(['limit' => 60]);

        self::assertSame(['Retry-After' => '60'], $error->headers);
        self::assertSame(['limit' => 60], $error->extensions);
    }

    public function testTheCauseIsReadBackAsThePreviousError(): void
    {
        $cause = new LogicException('constraint');

        self::assertSame($cause, new HttpException(409, 'Conflict.')->causedBy($cause)->getPrevious());
    }
}
