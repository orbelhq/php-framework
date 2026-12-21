<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use LogicException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;
use Orbel\Http\ResponseEmitter;
use Orbel\Http\UnsafeBodyException;
use Orbel\Tests\Fixtures\Sapi;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

final class ResponseEmitterTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testItSendsTheStatusLineEachHeaderValueAndTheBody(): void
    {
        require dirname(__DIR__, 2) . '/Fixtures/Overrides/sapi.php';
        $headers = ['Vary' => ['Accept', 'Origin'], 'Content-Type' => 'application/json'];
        $response = new Response(201, [...$headers, 'X-Content-Type-Options' => 'nosniff'], '{}');
        $response->getBody()->getContents();

        $this->expectOutputString('{}');
        new ResponseEmitter()->emit($response);

        self::assertSame(
            [
                ['HTTP/1.1 201 Created', true, 201],
                ['Vary: Accept', false, 0],
                ['Vary: Origin', false, 0],
                ['Content-Type: application/json', false, 0],
                ['X-Content-Type-Options: nosniff', false, 0],
            ],
            Sapi::$headers,
        );
        self::assertSame(['X-Powered-By'], Sapi::$removed);
    }

    #[RunInSeparateProcess]
    public function testABodyWithoutNosniffSendsNothing(): void
    {
        require dirname(__DIR__, 2) . '/Fixtures/Overrides/sapi.php';

        try {
            new ResponseEmitter()->emit(new Response(200, ['Content-Type' => 'text/html'], '<script>'));
            self::fail('A body without nosniff is refused.');
        } catch (UnsafeBodyException) {
            self::assertSame([], Sapi::$headers);
        }

        $this->expectOutputString('');
    }

    #[RunInSeparateProcess]
    #[TestWith(['OK', "/\r\nSet-Cookie: session=forged", 'Location: /\\r\\nSet-Cookie: session=forged'])]
    #[TestWith(['OK', "/a\0b", 'Location: /a\\000b'])]
    #[TestWith(['OK', "/\nX: y", 'Location: /\\nX: y'])]
    #[TestWith(["OK\r\nX: y", '/', 'HTTP/1.1 200 OK\\r\\nX: y'])]
    public function testAHeaderLineWithALineBreakOrANulByteSendsNothing(
        string $reason,
        string $location,
        string $shown,
    ): void {
        require dirname(__DIR__, 2) . '/Fixtures/Overrides/sapi.php';
        $response = self::createStub(ResponseInterface::class);
        $response->method('getBody')->willReturn(Stream::create(''));
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getProtocolVersion')->willReturn('1.1');
        $response->method('getReasonPhrase')->willReturn($reason);
        $response->method('getHeaders')->willReturn(['Location' => [$location]]);

        try {
            new ResponseEmitter()->emit($response);
            self::fail('A header line with a line break or a NUL byte is refused.');
        } catch (LogicException $error) {
            self::assertSame(
                sprintf('The header line "%s" holds a line break or a NUL byte.', $shown),
                $error->getMessage(),
            );
        }

        self::assertSame([], Sapi::$headers);
    }

    #[RunInSeparateProcess]
    public function testABodyThatCannotGoBackIsSentFromWhereItIs(): void
    {
        require dirname(__DIR__, 2) . '/Fixtures/Overrides/sapi.php';
        $body = self::createMock(StreamInterface::class);
        $body->method('getSize')->willReturn(2);
        $body->method('isSeekable')->willReturn(false);
        $body->expects(self::never())->method('rewind');
        $body->method('eof')->willReturnOnConsecutiveCalls(false, true);
        $body->method('read')->willReturn('{}');
        $headers = ['Content-Type' => 'application/json', 'X-Content-Type-Options' => 'nosniff'];

        $this->expectOutputString('{}');
        new ResponseEmitter()->emit(new Response(200, $headers, $body));
    }
}
