<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use LogicException;
use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\RoundRobin;
use Orbel\Http\Client\ServiceChoices;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Tests\Http\Client\Parcels\FirstCarrier;
use Orbel\Tests\Http\Client\Parcels\SecondCarrier;
use Override;
use PHPUnit\Framework\TestCase;
use Throwable;

final class RoundRobinTest extends TestCase
{
    /** @var array<int, string> what the job in progress keeps */
    private array $kept = [];

    #[Override]
    protected function setUp(): void
    {
        self::startWithNewTurns();
    }

    public function testGivesEachServiceItsTurn(): void
    {
        self::assertSame(['first', 'second', 'first'], [self::quote(), self::quote(), self::quote()]);
    }

    public function testCountsTheTurnsOfTheseServicesTogether(): void
    {
        $groups = [];
        RoundRobin::start(new ServiceChoices(new JobCalls(), static function (string $group) use (&$groups): int {
            $groups[] = $group;

            return 1;
        }));

        self::quote();

        self::assertSame([FirstCarrier::class . ' ' . SecondCarrier::class], $groups);
    }

    public function testSharesTheCallsByTheirWeights(): void
    {
        $carriers = RoundRobin::of(new FirstCarrier(), new SecondCarrier())->weights(1, 3);

        $quotes = array_map(static fn(): string => self::quote($carriers), range(1, 8));

        self::assertSame(['first' => 2, 'second' => 6], self::counted($quotes));
    }

    public function testAlwaysBeginsWithTheFirstServiceOfAFailover(): void
    {
        $carriers = RoundRobin::of(new FirstCarrier(), new SecondCarrier())->failover();

        self::assertSame(['first', 'first'], [self::quote($carriers), self::quote($carriers)]);
    }

    public function testCallsTheNextServiceWhenOneDidNothing(): void
    {
        $carriers = RoundRobin::of(new FirstCarrier(new ServiceUnavailable('')), new SecondCarrier());

        self::assertSame(['second', 'second'], [self::quote($carriers), self::quote($carriers)]);
    }

    public function testThrowsTheLastRefusalWhenEveryServiceRefuses(): void
    {
        $last = new ServiceUnavailable('The second one refuses.');

        self::assertSame($last, $this->failureInAJob(new ServiceUnavailable('The first one refuses.'), $last));
        self::assertSame([], $this->kept);
    }

    public function testCallsNoOtherServiceWhenOnePerhapsDidTheWork(): void
    {
        $lost = new ServiceFailed('No answer.');

        self::assertSame($lost, $this->failureInAJob($lost, null));
        self::assertSame([1 => FirstCarrier::class], $this->kept);
    }

    /** Many companies give a token first. The last call is the one that does the work (B37). */
    public function testCallsTheNextServiceWhenTheLastCallIsRefused(): void
    {
        $answers = new Answers('200-503-200-200');
        $request = Service::request();
        $used = [];
        $use = static function (object $carrier) use ($answers, $request, &$used): void {
            $used[] = $carrier::class;
            $request->post("{$answers->url}/token");
            $request->post($answers->url);
        };

        RoundRobin::of(new FirstCarrier(), new SecondCarrier())->call($use);

        self::assertSame([FirstCarrier::class, SecondCarrier::class], $used);
    }

    public function testCallsTheServiceOfTheEarlierTryAndNoOther(): void
    {
        $this->kept = [1 => SecondCarrier::class];
        $refusal = new ServiceUnavailable('');

        self::assertSame($refusal, $this->failureInAJob(null, $refusal));
        self::assertSame([1 => SecondCarrier::class], $this->kept);
    }

    public function testRefusesToReplaceAServiceThatPerhapsDidTheWork(): void
    {
        $this->kept = [1 => self::class];

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(self::class . ' perhaps did this already');

        $this->inAJob(RoundRobin::of(new FirstCarrier(), new SecondCarrier()));
    }

    public function testRefusesTheSameClassTwice(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('one is there twice');

        RoundRobin::of(new FirstCarrier(), new FirstCarrier());
    }

    private function failureInAJob(?Throwable $first, ?Throwable $second): ?Throwable
    {
        try {
            $this->inAJob(RoundRobin::of(new FirstCarrier($first), new SecondCarrier($second)));
        } catch (ServiceFailed|ServiceUnavailable $error) {
            return $error;
        }

        return null;
    }

    /** @param RoundRobin<FirstCarrier|SecondCarrier> $carriers */
    private function inAJob(RoundRobin $carriers): void
    {
        $keep = function (array $services): void {
            $this->kept = $services;
        };
        self::startWithNewTurns()->during($this->kept, $keep, static fn(): string => self::quote($carriers));
    }

    private static function startWithNewTurns(): ServiceChoices
    {
        $turn = 0;
        $choices = new ServiceChoices(new JobCalls(), static function () use (&$turn): int {
            return ++$turn;
        });
        RoundRobin::start($choices);

        return $choices;
    }

    /** @param ?RoundRobin<FirstCarrier|SecondCarrier> $carriers */
    private static function quote(?RoundRobin $carriers = null): string
    {
        $carriers ??= RoundRobin::of(new FirstCarrier(), new SecondCarrier());

        return $carriers->call(static fn(FirstCarrier|SecondCarrier $carrier): string => $carrier->quote());
    }

    /**
     * @param list<string> $quotes
     * @return array<string, int>
     */
    private static function counted(array $quotes): array
    {
        $counts = array_count_values($quotes);
        ksort($counts);

        return $counts;
    }
}
