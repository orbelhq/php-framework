<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Closure;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Jobs\Worker\HttpExchange;
use Orbel\Tests\Jobs\Children;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class HttpExchangeTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        pcntl_alarm(0);
    }

    public function testAnswersWithTheContentOfThePath(): void
    {
        $answer = self::answer("GET /metrics?a=1 HTTP/1.1\r\nHost: localhost\r\n\r\n");

        self::assertSame(
            "HTTP/1.1 200 \r\nContent-Type: text/plain\r\nContent-Length: 11\r\nConnection: close\r\n\r\nis /metrics",
            $answer,
        );
    }

    public function testDoesNotAnswerAReaderThatSaysNothing(): void
    {
        self::assertSame('', self::answer(''));
    }

    public function testGivesNoLengthToAnAnswerWithoutContent(): void
    {
        $answer = self::answer("GET / HTTP/1.1\r\n\r\n", static fn(): OutgoingResponse => new OutgoingResponse(204));

        self::assertSame("HTTP/1.1 204 \r\nConnection: close\r\n\r\n", $answer);
    }

    public function testLeavesASilentReaderAfterTwoSeconds(): void
    {
        [$reader, $server] = self::pair();
        $start = hrtime(true);

        Children::waitForEnd(Children::start(static fn() => HttpExchange::on($server)->run(self::says(...))));

        self::assertEqualsWithDelta(2, (hrtime(true) - $start) / 1_000_000_000, 1);
        self::assertIsResource($reader);
    }

    public function testGivesTwentySecondsToTheAnswer(): void
    {
        self::answer("GET / HTTP/1.1\r\n\r\n");

        self::assertEqualsWithDelta(20, pcntl_alarm(0), 1);
    }

    /** @param ?Closure(string): OutgoingResponse $answer */
    private static function answer(string $request, ?Closure $answer = null): string
    {
        [$reader, $server] = self::pair();
        fwrite($reader, $request);
        stream_socket_shutdown($reader, STREAM_SHUT_WR);

        HttpExchange::on($server)->run($answer ?? self::says(...));
        stream_set_blocking($reader, false);

        return (string) stream_get_contents($reader);
    }

    private static function says(string $path): OutgoingResponse
    {
        return new OutgoingResponse(200, "is {$path}", ['Content-Type' => 'text/plain']);
    }

    /** @return array{resource, resource} */
    private static function pair(): array
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

        return [
            $pair[0] ?? throw new RuntimeException('No pair of sockets.'),
            $pair[1] ?? throw new RuntimeException('No pair of sockets.'),
        ];
    }
}
