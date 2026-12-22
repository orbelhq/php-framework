<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use LogicException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;
use Orbel\Http\ResponseEmitter;
use Orbel\Http\UnsafeBodyException;
use Orbel\Tests\Fixtures\RecordingSapi;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

final class ResponseEmitterTest extends TestCase
{
    /** The lines that the 201 of testItSendsTheStatusLineEachHeaderValueAndTheBody() sends, a line per value. */
    private const array SENT = [
        'Vary: Accept',
        'Vary: Origin',
        'Content-Type: application/json',
        'X-Content-Type-Options: nosniff',
        'HTTP/1.1 201 Created',
    ];

    public function testItSendsTheStatusLineEachHeaderValueAndTheBody(): void
    {
        $sapi = new RecordingSapi();
        $headers = ['Vary' => ['Accept', 'Origin'], 'Content-Type' => 'application/json'];
        $response = new Response(201, [...$headers, 'X-Content-Type-Options' => 'nosniff'], '{}');
        $response->getBody()->getContents();

        $this->expectOutputString('{}');
        new ResponseEmitter($sapi)->emit($response);

        self::assertSame([201, self::SENT], [$sapi->status, $sapi->headers]);
        self::assertSame(['X-Powered-By'], $sapi->removed);
    }

    public function testTheAnswerOfAnErrorIsSentOnlyBeforeAnyOther(): void
    {
        $sapi = new RecordingSapi();
        $emitter = new ResponseEmitter($sapi);
        $answer = new Response(500, ['X-Content-Type-Options' => 'nosniff'], 'failed');

        $this->expectOutputString('failed');
        $emitter->emitFirst($answer);
        $emitter->emitFirst($answer);

        self::assertSame(['X-Content-Type-Options: nosniff', 'HTTP/1.1 500 Internal Server Error'], $sapi->headers);
    }

    public function testANoContentGoesWithoutAContentTypeOfPhp(): void
    {
        $sapi = new RecordingSapi();

        new ResponseEmitter($sapi)->emit(new Response(204, ['X-Content-Type-Options' => 'nosniff']));

        self::assertSame(['X-Content-Type-Options: nosniff', 'HTTP/1.1 204 No Content'], $sapi->headers);
        self::assertFalse($sapi->defaultType);
    }

    public function testABodyWithoutNosniffSendsNothing(): void
    {
        $sapi = new RecordingSapi();

        try {
            new ResponseEmitter($sapi)->emit(new Response(200, ['Content-Type' => 'text/html'], '<script>'));
            self::fail('A body without nosniff is refused.');
        } catch (UnsafeBodyException) {
            self::assertSame([], $sapi->headers);
        }

        $this->expectOutputString('');
    }

    #[TestWith(['OK', "/\r\nSet-Cookie: session=forged", 'Location: /\\r\\nSet-Cookie: session=forged'])]
    #[TestWith(['OK', "/a\0b", 'Location: /a\\000b'])]
    #[TestWith(['OK', "/\nX: y", 'Location: /\\nX: y'])]
    #[TestWith(["OK\r\nX: y", '/', 'HTTP/1.1 200 OK\\r\\nX: y'])]
    public function testAHeaderLineWithALineBreakOrANulByteSendsNothing(
        string $reason,
        string $location,
        string $shown,
    ): void {
        $sapi = new RecordingSapi();
        $response = self::redirect($reason, $location);

        try {
            new ResponseEmitter($sapi)->emit($response);
            self::fail('A header line with a line break or a NUL byte is refused.');
        } catch (LogicException $error) {
            self::assertSame(
                sprintf('The header line "%s" holds a line break or a NUL byte.', $shown),
                $error->getMessage(),
            );
        }

        self::assertSame([], $sapi->headers);
    }

    public function testABodyThatCannotGoBackIsSentFromWhereItIs(): void
    {
        $sapi = new RecordingSapi();
        $body = $this->bodyThatCannotGoBack();
        $headers = ['Content-Type' => 'application/json', 'X-Content-Type-Options' => 'nosniff'];

        $this->expectOutputString('{}');
        new ResponseEmitter($sapi)->emit(new Response(200, $headers, $body));
    }

    /**
     * A 200 with an empty body, whose reason phrase and `Location` are given as they are.
     */
    private static function redirect(string $reason, string $location): ResponseInterface
    {
        $response = self::createStub(ResponseInterface::class);
        $response->method('getBody')->willReturn(Stream::create(''));
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getProtocolVersion')->willReturn('1.1');
        $response->method('getReasonPhrase')->willReturn($reason);
        $response->method('getHeaders')->willReturn(['Location' => [$location]]);

        return $response;
    }

    /**
     * A body of `{}` that cannot seek and expects never to be rewound.
     */
    private function bodyThatCannotGoBack(): StreamInterface
    {
        $body = $this->createMock(StreamInterface::class);
        $body->method('getSize')->willReturn(2);
        $body->method('isSeekable')->willReturn(false);
        $body->expects(self::never())->method('rewind');
        $body->method('eof')->willReturnOnConsecutiveCalls(false, true);
        $body->method('read')->willReturn('{}');

        return $body;
    }
}
