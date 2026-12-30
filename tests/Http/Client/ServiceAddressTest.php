<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use LogicException;
use Orbel\Http\Client\ServiceAddress;
use Orbel\Http\Client\ServiceUnavailable;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ServiceAddressTest extends TestCase
{
    #[TestWith(['https://1.1.1.1/orders', '1.1.1.1:443', '1.1.1.1'], 'a public address')]
    #[TestWith(['https://[2606:4700::1]:8443/', '[2606:4700::1]:8443', '2606:4700::1'], 'a public IPv6 address')]
    #[TestWith(['http://127.0.0.1:8080/', '127.0.0.1:8080', '127.0.0.1'], 'a service of the network')]
    #[TestWith(['https://127.0.0.1:8080/', '127.0.0.1:8080', '127.0.0.1'], 'a service of the network, with https')]
    #[TestWith(['http://LOCALHOST/', 'localhost:80', '127.0.0.1'], 'a service of the network, by its name')]
    public function testFindsAService(string $url, string $name, string $machine): void
    {
        $address = ServiceAddress::of($url, ['127.0.0.1:8080', 'Localhost:80']);

        self::assertSame($name, $address->hostAndPort);
        self::assertContains($machine, $address->ipAddresses);
    }

    #[TestDox('Refuses $url')]
    #[TestWith(['https://127.0.0.1/'])]
    #[TestWith(['https://localhost/'])]
    #[TestWith(['https://127.1/'])]
    #[TestWith(['https://2130706433/'])]
    #[TestWith(['https://0x7f000001/'])]
    #[TestWith(['https://0.0.0.0/'])]
    #[TestWith(['https://[::1]/'])]
    #[TestWith(['https://[::ffff:127.0.0.1]/'])]
    #[TestWith(['https://169.254.169.254/latest/meta-data/'])]
    #[TestWith(['https://127.0.0.1:8081/'])]
    public function testRefusesAPrivateAddress(string $url): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is a private address.');

        ServiceAddress::of($url, ['127.0.0.1:8080']);
    }

    #[TestDox('Refuses $url without https')]
    #[TestWith(['http://1.1.1.1/'])]
    #[TestWith(['http://127.0.0.1:8081/'])]
    #[TestWith(['ftp://127.0.0.1:8080/'])]
    public function testRefusesAnAddressWithoutHttps(string $url): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must use https');

        ServiceAddress::of($url, ['127.0.0.1:8080']);
    }

    #[TestDox('Refuses "$url", that is not an address')]
    #[TestWith([''])]
    #[TestWith(['/orders'])]
    #[TestWith(['file:///etc/passwd'])]
    #[TestWith(['https://'])]
    #[TestWith(['https://ada:sk_1@1.1.1.1/'])]
    #[TestWith(['https://ada@1.1.1.1/'])]
    public function testRefusesWhatIsNotAnAddress(string $url): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is written like https://api.example.com/orders');

        ServiceAddress::of($url, []);
    }

    /** @param list<string> $expected */
    #[TestWith(['api.example.com:443', ['api.example.com:443:1.1.1.1,2606:4700::1111']], 'a name')]
    #[TestWith(['1.1.1.1:443', []], 'an address')]
    #[TestWith(['[2606:4700::1111]:443', []], 'an IPv6 address')]
    public function testTellsCurlWhichMachineANameIs(string $hostAndPort, array $expected): void
    {
        $address = new ServiceAddress("https://{$hostAndPort}/", $hostAndPort, ['1.1.1.1', '2606:4700::1111']);

        self::assertSame($expected, $address->resolution());
    }

    public function testSaysThatANameWithoutAMachineDidNothing(): void
    {
        $this->expectException(ServiceUnavailable::class);
        $this->expectExceptionMessage('No machine has the name of nowhere.invalid:443.');

        ServiceAddress::of('https://nowhere.invalid/', []);
    }
}
