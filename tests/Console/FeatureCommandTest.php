<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use InvalidArgumentException;
use Orbel\Console\FeatureCommand;
use Orbel\Routing\Features\FeatureStore;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Features\Guards;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FeatureCommandTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        Reader::ofTheLogs();
    }

    public function testShowsEachFeatureWithItsLastState(): void
    {
        $lines = self::said(self::command(TestDatabase::withCrates('sqlite:'), ['refund', 'quote']), 'refund', '10%');

        self::assertSame(['refund: 10% since 2026-12-29', 'quote: never changed'], $lines);
    }

    #[TestWith(['on', '29 days', 'on since 2026-12-29'], 'open for 29 days')]
    #[TestWith(['off', '30 days', 'off since 2026-12-29'], 'closed for 30 days')]
    #[TestWith(
        ['on', '30 days', "on since 2026-12-29. Everybody has it since 30 days: remove ->feature('refund') "
            . 'from its route (E19).'],
        'open for 30 days',
    )]
    public function testAsksToRemoveAFeatureThatEverybodyHasForAMonth(string $state, string $wait, string $line): void
    {
        $clock = new MovingClock();
        $command = self::command(TestDatabase::withCrates('sqlite:'), ['refund'], $clock);
        self::said($command, 'refund', $state);
        $clock->advance($wait);

        self::assertSame(["refund: {$line}"], self::said($command));
    }

    public function testRefusesAFeatureThatNoRouteNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No route has the feature "nothing". The features are: refund, quote (E15).');

        self::said(self::command(TestDatabase::withCrates('sqlite:'), ['refund', 'quote']), 'nothing', 'on');
    }

    public function testNeedsNoTableInAProjectWithoutFeatures(): void
    {
        $command = self::command(TestDatabase::empty('sqlite:'), []);

        self::assertSame(['No route has the word ->feature(…).'], self::said($command));
    }

    /** @param list<string> $names */
    private static function command(
        TestDatabase $base,
        array $names,
        MovingClock $clock = new MovingClock(),
    ): FeatureCommand {
        return new FeatureCommand(new FeatureStore($base->transaction, $clock, Guards::of()), $names, $clock);
    }

    /** @return list<string> */
    private static function said(FeatureCommand $command, string ...$words): array
    {
        $said = [];
        $command->run(array_values($words), static function (string $sentence) use (&$said): void {
            $said[] = $sentence;
        });

        return $said;
    }
}
