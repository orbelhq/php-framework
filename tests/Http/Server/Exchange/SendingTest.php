<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Exchange;

use Generator;
use Orbel\Http\Server\Exchange\Sending;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SendingTest extends TestCase
{
    #[TestWith([0])]
    #[TestWith([1])]
    #[TestWith([65_536])]
    #[TestWith([200_000])]
    public function testGivesTheWholeText(int $bytes): void
    {
        $text = substr(str_repeat('a parcel ', 30_000), 0, $bytes);
        $sending = new Sending(static fn(): bool => false);

        $this->expectOutputString($text);
        $sending->pieces([$text]);

        self::assertSame('', $sending->reason);
    }

    public function testLooksAtTheConnectionAfterEach64KilobytesOfALargePiece(): void
    {
        $sending = new Sending(static fn(): bool => true);

        $this->expectOutputString(str_repeat('a', 65_536));
        $sending->pieces([str_repeat('a', 200_000)]);

        self::assertSame('client_disconnected', $sending->reason);
    }

    public function testStopsWhenTheCallerLeaves(): void
    {
        $sending = new Sending(static fn(): bool => true);

        $this->expectOutputString('one');
        $sending->pieces(['one', 'two']);

        self::assertSame('client_disconnected', $sending->reason);
    }

    public function testSaysThatTheCallerWasTooSlowWhenItReadNothing(): void
    {
        $sending = new Sending(static fn(): bool => true, secondsOfSilence: 0);

        $this->expectOutputString('one');
        $sending->pieces(['one', 'two']);

        self::assertSame('send_timeout', $sending->reason);
    }

    public function testStopsACallerThatReadsTooSlowly(): void
    {
        $sending = new Sending(static fn(): bool => false, mostSeconds: 1);

        $this->expectOutputString('onetwo');
        $sending->pieces(self::slowly());

        self::assertSame('send_timeout', $sending->reason);
    }

    /** @return Generator<string> */
    private static function slowly(): Generator
    {
        yield 'one';
        usleep(600_000);
        yield 'two';
        usleep(600_000);
        yield 'three';
    }
}
