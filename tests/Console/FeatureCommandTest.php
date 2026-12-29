<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use InvalidArgumentException;
use Orbel\Console\FeatureCommand;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\MovingClock;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FeatureCommandTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        Reader::ofTheLogs();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsEachFeatureWithItsLastState(string $server): void
    {
        $clock = new MovingClock();
        $features = self::features(TestDatabase::withCrates($server), $clock);

        $features->change('refund', '10%');
        $clock->advance('1 day');
        $features->change('refund', '20%');

        self::assertSame(['refund: 20% since 2026-12-30', 'quote: never changed'], $features->lines());
    }

    public function testAsksToRemoveAFeatureThatEverybodyHasForAMonth(): void
    {
        $clock = new MovingClock();
        $features = self::features(TestDatabase::withCrates('sqlite:'), $clock);
        $features->change('refund', 'on');

        $clock->advance('29 days');
        $features->change('refund', 'on');
        self::assertStringNotContainsString('remove', implode('', $features->lines()));

        $clock->advance('1 day');
        self::assertStringContainsString("remove ->feature('refund') from its route", implode('', $features->lines()));
    }

    public function testKeepsAFeatureThatIsClosedForAMonth(): void
    {
        $clock = new MovingClock();
        $features = self::features(TestDatabase::withCrates('sqlite:'), $clock);
        $features->change('refund', 'off');
        $clock->advance('30 days');

        self::assertStringNotContainsString('remove', implode('', $features->lines()));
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

    #[TestWith(['nothing', 'on', '"nothing"'], 'an unknown feature')]
    #[TestWith(['refund', 'maybe', '"maybe"'], 'an unknown state')]
    #[TestWith(['refund', '100%', 'Write on for everybody'], 'a share that has a word')]
    public function testRefusesWhatDoesNotExist(string $name, string $state, string $says): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($says);

        self::features(TestDatabase::withCrates('sqlite:'))->change($name, $state);
    }

    public function testNeedsNoTableInAProjectWithoutFeatures(): void
    {
        $features = new FeatureCommand(TestDatabase::empty('sqlite:')->transaction, [], new MovingClock());

        self::assertSame(['No route has the word ->feature(…).'], $features->lines());
    }

    private static function features(TestDatabase $base, MovingClock $clock = new MovingClock()): FeatureCommand
    {
        return new FeatureCommand($base->transaction, ['refund', 'quote'], $clock);
    }
}
