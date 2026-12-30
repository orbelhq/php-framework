<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use LogicException;
use Orbel\Http\Client\RequestHeaders;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RequestHeadersTest extends TestCase
{
    public function testKeepsTheLastValueOfAName(): void
    {
        $headers = new RequestHeaders()->with(['X-Shelf' => 'a', 'X-Empty' => ' '])->with(['x-shelf' => 'b']);

        self::assertSame(['x-shelf: b', 'x-empty;'], $headers->lines());
        self::assertSame(['b', ''], [$headers->value('X-SHELF'), $headers->value('X-Other')]);
    }

    #[TestDox('Refuses $name, that the core writes')]
    #[TestWith(['Host'])]
    #[TestWith(['content-length'])]
    #[TestWith(['Transfer-Encoding'])]
    #[TestWith(['Connection'])]
    #[TestWith(['Traceparent'])]
    #[TestWith(['tracestate'])]
    public function testRefusesAHeaderOfTheCore(string $name): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("The core writes the header {$name} of a call.");

        new RequestHeaders()->with([$name => 'a']);
    }

    #[TestWith(['X-Shelf', "a\r\nHost: evil.test"], 'a second line')]
    #[TestWith(['X-Shelf', "a\nb"], 'a new line')]
    #[TestWith(['X-Shelf', "a\0"], 'a byte that ends a text')]
    #[TestWith(["X-Shelf: a\r\nHost", 'a'], 'a name with a line')]
    #[TestWith(['', 'a'], 'no name')]
    public function testRefusesWhatWouldWriteAnotherHeader(string $name, string $value): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('or its value has two lines');

        new RequestHeaders()->with([$name => $value]);
    }

    public function testNeverSaysTheValueThatItRefuses(): void
    {
        try {
            new RequestHeaders()->with(['Authorization' => "sk_1\n"]);
            self::fail('Nothing is refused.');
        } catch (LogicException $refusal) {
            self::assertStringNotContainsString('sk_1', (string) $refusal);
        }
    }
}
