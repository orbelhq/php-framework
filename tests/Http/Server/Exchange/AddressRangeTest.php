<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Exchange;

use Orbel\Http\Server\Exchange\AddressRange;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AddressRangeTest extends TestCase
{
    #[TestDox('$range holds $address')]
    #[TestWith(['192.0.2.1', '192.0.2.1'])]
    #[TestWith(['10.0.0.0/8', '10.255.255.255'])]
    #[TestWith(['172.16.0.0/12', '172.31.255.255'])]
    #[TestWith(['0.0.0.0/0', '203.0.113.7'])]
    #[TestWith(['2001:db8::/33', '2001:db8:7fff::1'])]
    #[TestWith(['::1', '0:0:0:0:0:0:0:1'])]
    public function testHoldsAnAddress(string $range, string $address): void
    {
        self::assertTrue(AddressRange::read($range)?->contains($address));
    }

    #[TestDox('$range does not hold $address')]
    #[TestWith(['192.0.2.1', '192.0.2.2'])]
    #[TestWith(['10.0.0.0/8', '11.0.0.0'])]
    #[TestWith(['172.16.0.0/12', '172.32.0.0'])]
    #[TestWith(['0.0.0.0/0', '::1'])]
    #[TestWith(['2001:db8::/33', '2001:db8:8000::1'])]
    #[TestWith(['10.0.0.0/8', 'unknown'])]
    public function testLeavesTheOthersOut(string $range, string $address): void
    {
        self::assertFalse(AddressRange::read($range)?->contains($address));
    }

    #[TestDox('Does not read "$text"')]
    #[TestWith([''])]
    #[TestWith(['proxy.example'])]
    #[TestWith(['10.0.0.0/33'])]
    #[TestWith(['10.0.0.0/'])]
    #[TestWith(['10.0.0.0/-1'])]
    #[TestWith(['::/129'])]
    public function testReadsNothingElse(string $text): void
    {
        self::assertNull(AddressRange::read($text));
    }
}
