<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use JsonException;
use Orbel\Console\TerminalJson;
use PHPUnit\Framework\TestCase;

final class TerminalJsonTest extends TestCase
{
    public function testEveryCharacterOutsideAsciiAndDelIsEscapedAndSlashesAreKept(): void
    {
        self::assertSame(
            '{"path":"/v1/caf\u00e9\u009b\u202e\u007f"}',
            TerminalJson::encode(['path' => "/v1/café\u{9b}\u{202e}\x7f"]),
        );
    }

    public function testAFloatKeepsItsZeroFraction(): void
    {
        self::assertSame('{"ratio":1.0}', TerminalJson::encode(['ratio' => 1.0]));
    }

    public function testTextThatIsNoUtf8IsRefused(): void
    {
        $this->expectException(JsonException::class);

        TerminalJson::encode("\xff");
    }
}
