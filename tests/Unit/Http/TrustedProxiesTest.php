<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use InvalidArgumentException;
use Nyholm\Psr7\ServerRequest;
use Orbel\Http\TrustedProxies;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrustedProxiesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function requests(): iterable
    {
        yield 'a direct client' => ['203.0.113.9', '198.51.100.7', '203.0.113.9'];

        yield 'a proxy without header' => ['192.0.2.1', '', '192.0.2.1'];

        yield 'a client behind a proxy' => ['192.0.2.1', '198.51.100.7', '198.51.100.7'];

        yield 'a forged entry on the left' => ['192.0.2.1', '6.6.6.6, 198.51.100.7, 10.1.2.3', '198.51.100.7'];

        yield 'only proxies' => ['192.0.2.1', '10.9.9.9, 10.1.2.3', '10.9.9.9'];

        yield 'an entry that is not an address' => ['192.0.2.1', '198.51.100.7, not-an-ip', '192.0.2.1'];

        yield 'an IPv4 proxy mapped in IPv6' => ['::ffff:192.0.2.1', '2001:db8::1', '2001:db8::1'];
    }

    #[DataProvider('requests')]
    public function testTheClientIpIsReadFromTrustedProxiesOnly(string $remote, string $forwarded, string $client): void
    {
        $proxies = new TrustedProxies('10.0.0.0/8, 192.0.2.1');
        $headers = $forwarded === '' ? [] : ['X-Forwarded-For' => $forwarded];
        $request = new ServerRequest('GET', '/', $headers, serverParams: ['REMOTE_ADDR' => $remote]);

        self::assertSame($client, $proxies->clientIp($request));
    }

    public function testWithoutProxiesTheHeaderIsNeverRead(): void
    {
        $headers = ['X-Forwarded-For' => '198.51.100.7'];
        $request = new ServerRequest('GET', '/', $headers, serverParams: ['REMOTE_ADDR' => '192.0.2.1']);

        self::assertSame('192.0.2.1', (new TrustedProxies())->clientIp($request));
    }

    public function testARangeCanEndInsideAByte(): void
    {
        $proxies = new TrustedProxies('172.16.0.0/12');
        $behind = static fn(string $proxy): ServerRequest => new ServerRequest(
            'GET',
            '/',
            ['X-Forwarded-For' => '198.51.100.7'],
            serverParams: ['REMOTE_ADDR' => $proxy],
        );

        self::assertSame('198.51.100.7', $proxies->clientIp($behind('172.31.255.1')));
        self::assertSame('172.32.0.1', $proxies->clientIp($behind('172.32.0.1')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongEntries(): iterable
    {
        yield 'a host name' => ['10.0.0.0/8,proxy.local'];

        yield 'a prefix too long' => ['10.0.0.0/33'];

        yield 'a prefix that is not a number' => ['10.0.0.0/x'];

        yield 'two prefixes' => ['10.0.0.0/8/1'];
    }

    #[DataProvider('wrongEntries')]
    public function testAWrongEntryIsRefused(string $ranges): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TrustedProxies($ranges);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function ranges(): iterable
    {
        yield 'a /14 that ends inside the second byte' => ['10.0.0.0/14', '10.3.255.1', true];

        yield 'the first bit past a /12' => ['10.0.0.0/12', '10.16.0.1', false];

        yield 'another first byte under a /12' => ['10.0.0.0/12', '11.0.0.1', false];

        yield 'a full IPv4 address' => ['10.0.0.1/32', '10.0.0.1', true];

        yield 'an IPv6 address that ends like an IPv4 one' => ['10.0.0.0/8', '2001:db8::a01:203', false];

        yield 'an IPv4-compatible IPv6 address' => ['10.0.0.0/8', '::a01:203', false];

        yield 'a remote address that is not one' => ['10.0.0.0/8', '', false];
    }

    #[DataProvider('ranges')]
    public function testARangeTrustsItsAddressesOnly(string $ranges, string $remote, bool $trusted): void
    {
        $request = new ServerRequest(
            'GET',
            '/',
            ['X-Forwarded-For' => '198.51.100.7'],
            serverParams: ['REMOTE_ADDR' => $remote],
        );

        self::assertSame($trusted ? '198.51.100.7' : $remote, (new TrustedProxies($ranges))->clientIp($request));
    }
}
