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

    public function testKeepsTwoHundredCharacters(): void
    {
        self::assertSame(str_repeat('é', 200), FileName::of(str_repeat('é', 201)));
    }
}
