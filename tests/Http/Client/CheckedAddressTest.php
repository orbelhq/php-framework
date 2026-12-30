<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use LogicException;
use Orbel\Http\Client\CheckedAddress;
use Orbel\Http\Client\ServiceAddress;
use Orbel\Http\Client\ServiceUnavailable;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CheckedAddressTest extends TestCase
{
    private const array MACHINES = ['1.1.1.1', '2606:4700::1111'];

    /** @param list<string> $expected */
    #[TestWith(['api.example.com', ['api.example.com:443:1.1.1.1,2606:4700::1111']], 'a name')]
    #[TestWith(['1.1.1.1', []], 'an address')]
    #[TestWith(['[2606:4700::1111]', []], 'an IPv6 address')]
    public function testTellsCurlWhichMachinesANameHas(string $host, array $expected): void
    {
        $address = CheckedAddress::of(ServiceAddress::of("https://{$host}/", []), self::MACHINES);

        self::assertSame($expected, $address->resolution);
    }

    public function testRefusesANameWithOnePrivateMachine(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('api.example.com:443 is a private address.');

        CheckedAddress::of(ServiceAddress::of('https://api.example.com/', []), ['1.1.1.1', '10.0.0.7']);
    }

    public function testSaysThatANameWithoutAMachineDidNothing(): void
    {
        $this->expectException(ServiceUnavailable::class);
        $this->expectExceptionMessage('No machine has the name of nowhere.invalid:443.');

        ServiceAddress::of('https://nowhere.invalid/', [])->lookUp();
    }
}
