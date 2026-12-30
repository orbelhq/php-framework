<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\PublicAddress;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PublicAddressTest extends TestCase
{
    #[TestDox('$address is public')]
    #[TestWith(['1.1.1.1'])]
    #[TestWith(['2606:4700::1111'])]
    #[TestWith(['64:ff9b::101:101'])]
    public function testAcceptsAnAddressOfTheInternet(string $address): void
    {
        self::assertTrue(PublicAddress::are([$address]));
    }

    #[TestDox('$address is private')]
    #[TestWith(['127.0.0.1'])]
    #[TestWith(['0.0.0.0'])]
    #[TestWith(['10.0.0.1'])]
    #[TestWith(['172.16.0.1'])]
    #[TestWith(['192.168.1.1'])]
    #[TestWith(['100.64.0.1'])]
    #[TestWith(['169.254.169.254'])]
    #[TestWith(['::1'])]
    #[TestWith(['::ffff:127.0.0.1'])]
    #[TestWith(['fd00:ec2::254'])]
    #[TestWith(['fe80::1'])]
    #[TestWith(['2002:7f00:1::'])]
    #[TestWith(['64:ff9b::a9fe:a9fe'])]
    #[TestWith(['64:ff9b:1::1'])]
    #[TestWith(['::a9fe:a9fe'])]
    #[TestWith(['fec0::1'])]
    #[TestWith(['ff02::1'])]
    #[TestWith(['224.0.0.1'])]
    #[TestWith(['192.0.0.192'])]
    #[TestWith(['168.63.129.16'])]
    public function testRefusesAnAddressOfANetwork(string $address): void
    {
        self::assertFalse(PublicAddress::are([$address]));
    }

    public function testRefusesANameThatAlsoHasAPrivateAddress(): void
    {
        self::assertTrue(PublicAddress::are(['1.1.1.1', '8.8.8.8']));
        self::assertFalse(PublicAddress::are(['1.1.1.1', '10.0.0.1']));
        self::assertFalse(PublicAddress::are(['10.0.0.1', '1.1.1.1']));
    }
}
