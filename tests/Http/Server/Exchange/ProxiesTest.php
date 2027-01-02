<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Exchange;

use APCUIterator;
use InvalidArgumentException;
use Orbel\Http\Server\Exchange\Proxies;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ProxiesTest extends TestCase
{
    #[TestWith(['203.0.113.7', '', '203.0.113.7'], 'no proxy')]
    #[TestWith(['10.0.0.1', '203.0.113.7', '203.0.113.7'], 'a proxy')]
    #[TestWith(['10.0.0.1', '203.0.113.7, 10.0.0.2', '203.0.113.7'], 'two proxies')]
    #[TestWith(['10.0.0.1', '198.51.100.9, 203.0.113.7', '203.0.113.7'], 'a visitor who lies about its address')]
    #[TestWith(['203.0.113.7', '198.51.100.9', '203.0.113.7'], 'a visitor who acts as a proxy')]
    #[TestWith(['10.0.0.1', '', '10.0.0.1'], 'a proxy that says nothing')]
    #[TestWith(['10.0.0.1', '203.0.113.7, unknown', '10.0.0.1'], 'a proxy that does not know')]
    #[TestWith(['10.0.0.1', '10.0.0.3, 10.0.0.2', '10.0.0.3'], 'a machine of the network')]
    public function testFindsTheAddressOfTheVisitor(string $connected, string $forwarded, string $clientIp): void
    {
        self::assertSame($clientIp, self::proxies()->clientIp($connected, $forwarded));
    }

    public function testNoticesOnceForTheWholeServerAProxyThatNobodyDeclared(): void
    {
        apcu_clear_cache();
        $reader = Reader::ofTheLogs();

        self::proxies()->clientIp('10.0.0.1', '203.0.113.7');
        self::proxies()->clientIp('192.0.2.1', '203.0.113.7');
        self::proxies()->clientIp('192.0.2.1', '203.0.113.8');

        $lines = $reader->lines();
        self::assertSame(['proxy.not_declared'], array_column($lines, 'event.name'));
        self::assertSame(['192.0.2.1'], array_column($lines, 'network.peer.address'));
    }

    public function testNoticesAgainAfterAMinute(): void
    {
        apcu_clear_cache();
        $reader = Reader::ofTheLogs();
        self::proxies()->clientIp('192.0.2.1', '203.0.113.7');
        $notices = iterator_to_array(new APCUIterator('/proxy-is-not-declared/', APC_ITER_TTL), preserve_keys: false);
        self::assertSame([['ttl' => 60]], $notices);

        apcu_clear_cache();
        self::proxies()->clientIp('192.0.2.1', '203.0.113.7');

        self::assertCount(2, $reader->lines());
    }

    #[TestDox('Names TRUSTED_PROXIES when it holds "$address"')]
    #[TestWith([''])]
    #[TestWith(['proxy.example'])]
    #[TestWith(['10.0.0.0/33'])]
    public function testNamesASettingThatIsWrong(string $address): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs(
            'TRUSTED_PROXIES is wrong. Write addresses such as 10.0.0.0/8 with commas between them, or none (O13).',
        );

        Proxies::at(['10.0.0.0/8', $address]);
    }

    private static function proxies(): Proxies
    {
        return Proxies::at(['10.0.0.0/8']);
    }
}
