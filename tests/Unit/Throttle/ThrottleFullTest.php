<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Throttle;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Orbel\Cache\BoundedCounter;
use Orbel\Cache\Cache;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\FullCounter;
use Orbel\Throttle\Throttle;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A counter that takes no new client: a flood of addresses never costs the others their requests, and never
 * passes without a limit.
 */
final class ThrottleFullTest extends TestCase
{
    /** A window that no test outlasts: it ends in 2286. */
    private const int WINDOW = 10_000_000_000;

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-flood-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    #[TestWith(['203.0.113.9', '203.0.7.7', '203.1.113.9'])]
    #[TestWith(['2001:db8::1', '2001:db8:ffff::1', '2001:db9::1'])]
    #[TestWith(['unknown', 'unknown', 'other'])]
    public function testNewClientsShareTheLimitOfTheirNetwork(string $address, string $neighbour, string $other): void
    {
        $throttle = self::throttle(['throttle-1-1000000000' => 1, 'throttle-network-1-1000000000' => 9]);

        self::assertSame([200, 200], [self::statusOf($throttle, '192.0.2.1'), self::statusOf($throttle, $address)]);
        self::assertSame([429, 200], [self::statusOf($throttle, $neighbour), self::statusOf($throttle, $other)]);
        self::assertSame(429, self::statusOf($throttle, '192.0.2.1'));
    }

    public function testTheNetworksThatCannotBeCountedShareOneLimit(): void
    {
        $throttle = self::throttle([
            'throttle-1-1000000000' => 1,
            'throttle-network-1-1000000000' => 1,
            'throttle-others-1-1000000000' => 1,
        ]);
        $addresses = ['192.0.2.1', '198.51.100.1', '203.0.113.9', '2001:db8::1', '10.0.0.1'];

        self::assertSame([200, 200, 200, 429, 429], self::statusesOf($throttle, $addresses));
        self::assertSame([429, 429, 429, 429, 429], self::statusesOf($throttle, $addresses));
    }

    public function testARequestThatNothingCountsIsRefused(): void
    {
        $response = self::response(self::throttle([]), '203.0.113.9');

        self::assertSame(429, $response->getStatusCode());
        self::assertStringContainsString(';a=0;', $response->getHeaderLine('RateLimit'));
        self::assertNotSame('', $response->getHeaderLine('Retry-After'));
    }

    /**
     * The counter of Orbel, full of clients and of networks: five hundred addresses more get the requests of one.
     */
    public function testAFloodOfAddressesNeverPassesWithoutLimit(): void
    {
        $cache = new Cache($this->directory);
        $throttle = new Throttle($cache)->allowing(3, self::WINDOW);

        self::assertSame(200, self::statusOf($throttle, '192.0.2.1'));

        foreach (['throttle', 'throttle-network'] as $family) {
            $tally = sprintf('orbel.counted.%s-3-%d.%2$d.0', $family, self::WINDOW);
            $cache->set($tally, BoundedCounter::KEYS);
        }

        $address = static fn(int $client): string => sprintf('2001:%x::1', $client);
        $statuses = array_count_values(self::statusesOf($throttle, array_map($address, range(1, 500))));
        self::assertSame([200 => 3, 429 => 497], $statuses);
        self::assertSame(200, self::statusOf($throttle, '192.0.2.1'));
    }

    /**
     * @param array<string, int> $free
     */
    private static function throttle(array $free): Throttle
    {
        return new Throttle(new FullCounter($free))->allowing(1, 1_000_000_000);
    }

    /**
     * @param list<string> $addresses
     *
     * @return list<int>
     */
    private static function statusesOf(Throttle $throttle, array $addresses): array
    {
        return array_map(static fn(string $address): int => self::statusOf($throttle, $address), $addresses);
    }

    private static function statusOf(Throttle $throttle, string $address): int
    {
        return self::response($throttle, $address)->getStatusCode();
    }

    private static function response(Throttle $throttle, string $address): ResponseInterface
    {
        $request = new ServerRequest('GET', '/ping', serverParams: ['REMOTE_ADDR' => $address]);

        return $throttle->process($request, new class implements RequestHandlerInterface {
            #[Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        });
    }
}
