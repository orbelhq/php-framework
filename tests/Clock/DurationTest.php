<?php

declare(strict_types=1);

namespace Orbel\Tests\Clock;

use Orbel\Clock\Duration;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DurationTest extends TestCase
{
    #[TestDox('Reads "$text" as $seconds seconds')]
    #[TestWith(['1 second', 1])]
    #[TestWith(['30 seconds', 30])]
    #[TestWith(['15 minutes', 900])]
    #[TestWith(['2 hours', 7_200])]
    #[TestWith(['9999 days', 863_913_600])]
    public function testReadsADuration(string $text, int $seconds): void
    {
        self::assertSame($seconds, Duration::inSeconds($text));
    }

    #[TestDox('Does not read "$text"')]
    #[TestWith([''])]
    #[TestWith(['30'])]
    #[TestWith(['minute'])]
    #[TestWith(['0 seconds'])]
    #[TestWith(['1.5 hours'])]
    #[TestWith(['10000 days'])]
    #[TestWith(["1 day\n"])]
    public function testReadsNothingElse(string $text): void
    {
        self::assertNull(Duration::inSeconds($text));
    }
}
