<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Mcp;

use Orbel\Mcp\ProtocolVersion;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ProtocolVersionTest extends TestCase
{
    #[TestWith(['2025-03-26', '2025-03-26'])]
    #[TestWith(['2026-07-28', '2025-11-25'])]
    #[TestWith(['1999-01-01', '2025-11-25'])]
    #[TestWith([null, '2025-11-25'])]
    public function testAHandshakeAgreesOnTheVersionAskedForOrOnTheLatestOne(mixed $asked, string $agreed): void
    {
        self::assertSame($agreed, ProtocolVersion::agreed($asked));
    }
}
