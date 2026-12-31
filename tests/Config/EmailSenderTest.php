<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\EmailSender;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EmailSenderTest extends TestCase
{
    #[TestWith(['shop@example.com', ''], 'an address')]
    #[TestWith(['Pâtisserie Noël, Dakar <shop@example.com>', 'Pâtisserie Noël, Dakar'], 'a name and an address')]
    public function testReadsWhoWrites(string $written, string $name): void
    {
        $sender = EmailSender::of($written);

        self::assertSame([$name, 'shop@example.com'], [$sender->name, $sender->address]);
    }

    #[TestWith(['My Shop'], 'a name alone')]
    #[TestWith(['<shop@example.com>'], 'signs without a name')]
    #[TestWith(['"My Shop" <shop@example.com>'], 'quotes, that people would read')]
    #[TestWith(["My Shop\r\nBcc: eve@example.com <shop@example.com>"], 'a line break in the name')]
    #[TestWith(["shop@example.com\nBcc: eve@example.com"], 'a line break after the address')]
    #[TestWith(["My Shop <shop@example.com>\n"], 'a line break at the end')]
    #[TestWith(["\xFF <shop@example.com>"], 'a name that is not in UTF-8')]
    public function testRefusesAnythingElse(string $written): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/\AEMAIL_FROM is shop@example.com, or /');

        EmailSender::of($written);
    }
}
