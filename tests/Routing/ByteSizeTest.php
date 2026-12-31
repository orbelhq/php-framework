<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use Orbel\Routing\ByteSize;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ByteSizeTest extends TestCase
{
    #[TestWith(['1 KB', 1_024], 'kilobytes')]
    #[TestWith(['5 MB', 5_242_880], 'megabytes')]
    #[TestWith(['5MB', null], 'no space')]
    #[TestWith(['0 MB', null], 'nothing')]
    #[TestWith(['5 GB', null], 'another unit')]
    public function testReadsASizeInWords(string $text, ?int $bytes): void
    {
        self::assertSame($bytes, ByteSize::inBytes($text));
    }
}
