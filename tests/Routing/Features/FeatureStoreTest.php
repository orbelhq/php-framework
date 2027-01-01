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

        $features->change('refund', 'AnnOnly');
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
    #[TestWith(['BobOnly', 'the name of one guard of the project'], 'a guard that the project does not have')]
    #[TestWith(['100%', 'Write on for everybody'], 'a share that has a word')]
    public function testRefusesAStateThatDoesNotExist(string $state, string $says): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($says);

        self::features(TestDatabase::withCrates('sqlite:'))->change('refund', $state);
    }

    public function testKeepsTheNameOfAGuardOf100Characters(): void
    {
        $name = self::guardOf(100);
        $features = self::features(TestDatabase::withCrates('sqlite:'), guard: $name);

        $features->change('refund', $name);

        self::assertSame($name, $features->changes()['refund']->state ?? '');
    }

    public function testRefusesTheNameOfAGuardOf101Characters(): void
    {
        $name = self::guardOf(101);
        $features = self::features(TestDatabase::withCrates('sqlite:'), guard: $name);

        $this->expectExceptionMessage('of 100 characters at most');

        $features->change('refund', $name);
    }

    /** @return class-string<AnnOnly> */
    private static function guardOf(int $characters): string
    {
        $name = str_repeat('A', $characters);
        class_alias(AnnOnly::class, $name);

        return is_a($name, AnnOnly::class, true) ? $name : self::fail('There is no alias.');
    }

    /** @param class-string<AnnOnly> $guard */
    private static function features(
        TestDatabase $base,
        MovingClock $clock = new MovingClock(),
        string $guard = AnnOnly::class,
    ): FeatureStore {
        return new FeatureStore($base->transaction, $clock, Guards::of($guard));
    }
}
