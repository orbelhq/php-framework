<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use Orbel\Files\FileName;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FileNameTest extends TestCase
{
    #[TestWith(["reçu d'Ada; 1.pdf", "reçu d'Ada; 1.pdf"], 'what people write')]
    #[TestWith(['../../a.pdf', 'a.pdf'], 'a path')]
    #[TestWith(['C:\\Users\\ada\\a.pdf', 'a.pdf'], 'a path of Windows')]
    #[TestWith(["a\r\nSet-Cookie: b\0.pdf", 'aSet-Cookie: b.pdf'], 'lines')]
    #[TestWith(["a\u{202E}fdp.exe", 'afdp.exe'], 'letters that go backwards')]
    #[TestWith(["a\xFF.pdf", 'a?.pdf'], 'what is not UTF-8')]
    #[TestWith(['folder/', 'file'], 'only a folder')]
    #[TestWith([' ', 'file'], 'only a space')]
    public function testKeepsWhatAPersonCanRead(string $given, string $name): void
    {
        self::assertSame($name, FileName::of($given));
    }

    #[TestWith(['bill.pdf', "filename=\"bill.pdf\"; filename*=UTF-8''bill.pdf"], 'a simple name')]
    #[TestWith(["reçu d'Ada.pdf", "filename=\"re_u d'Ada.pdf\"; filename*=UTF-8''re%C3%A7u%20d%27Ada.pdf"], 'letters')]
    #[TestWith(['a"b%41\\c', "filename=\"a_b_41_c\"; filename*=UTF-8''a%22b%2541%5Cc"], 'the marks of a header')]
    public function testWritesANameInAHeader(string $name, string $parameters): void
    {
        self::assertSame($parameters, FileName::inHeader($name));
    }

    public function testKeepsTwoHundredCharacters(): void
    {
        self::assertSame(str_repeat('é', 200), FileName::of(str_repeat('é', 201)));
    }
}
