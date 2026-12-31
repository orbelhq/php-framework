<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\ServiceNames;
use Orbel\Tests\Jobs\Children;
use Override;
use PHPUnit\Framework\TestCase;

final class ServiceNamesTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    public function testNamesTheFirstServices(): void
    {
        $names = new ServiceNames(most: 2);
        $services = ['a.example:443', 'b.example:443', 'a.example:443', 'c.example:443'];
        array_map($names->keep(...), $services);

        $hosts = array_map($names->hostOf(...), $services);

        self::assertSame(['a.example', 'b.example', 'a.example', '_OTHER'], $hosts);
    }

    public function testKeepsNoMoreServicesThanItsPlaces(): void
    {
        $names = new ServiceNames(most: 1);
        array_map($names->keep(...), ['a.example:8443', 'b.example:443']);

        self::assertSame(['a.example:8443'], $names->all());
    }

    public function testCountsRightWhenSeveralThreadsMeetTheSameServicesTogether(): void
    {
        $together = hrtime(true) + 200_000_000;
        $children = array_map(static fn(): mixed => Children::start(static function () use ($together): void {
            time_nanosleep(0, max(0, $together - hrtime(true)));
            self::hostsOf200Services();
        }), range(1, 8));
        array_map(Children::waitForEnd(...), $children);

        self::assertCount(100, array_keys(self::hostsOf200Services(), '_OTHER', true));
    }

    /** @return list<string> */
    private static function hostsOf200Services(): array
    {
        $services = array_map(static fn(int $number): string => "s{$number}.example:443", range(1, 200));

        array_map(new ServiceNames()->keep(...), $services);

        return array_map(new ServiceNames()->hostOf(...), $services);
    }
}
