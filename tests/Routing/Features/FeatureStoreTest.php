<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Features;

use InvalidArgumentException;
use Orbel\Routing\Features\FeatureChange;
use Orbel\Routing\Features\FeatureStore;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FeatureStoreTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        Reader::ofTheLogs();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheLastChangeOfAFeature(string $server): void
    {
        $clock = new MovingClock();
        $features = self::features(TestDatabase::withCrates($server), $clock);

        $features->change('refund', '10%');
        $clock->advance('1 day');
        $features->change('refund', '20%');

        self::assertEquals(['refund' => new FeatureChange('20%', $clock->now())], $features->changes());
    }

    public function testWritesAChangeInTheLogs(): void
    {
        $reader = Reader::ofTheLogs();

        self::features(TestDatabase::withCrates('sqlite:'))->change('refund', '10%');

        $line = $reader->lines()[0] ?? [];
        self::assertSame(
            ['feature.changed', 'refund', '10%'],
            [$line['event.name'] ?? '', $line['feature.name'] ?? '', $line['feature.state'] ?? ''],
        );
    }

    #[TestWith(['maybe', '"maybe"'], 'an unknown state')]
    #[TestWith(['100%', 'Write on for everybody'], 'a share that has a word')]
    public function testRefusesAStateThatDoesNotExist(string $state, string $says): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($says);

        self::features(TestDatabase::withCrates('sqlite:'))->change('refund', $state);
    }

    private static function features(TestDatabase $base, MovingClock $clock = new MovingClock()): FeatureStore
    {
        return new FeatureStore($base->transaction, $clock);
    }
}
