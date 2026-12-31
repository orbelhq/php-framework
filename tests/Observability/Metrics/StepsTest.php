<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Metrics;

use Orbel\Observability\Metrics\RequestStep;
use Orbel\Observability\Metrics\StartStep;
use Orbel\Observability\Metrics\Steps;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StepsTest extends TestCase
{
    private int $now = 0;

    public function testMeasuresEachStepAndAddsUpTheOneThatComesBack(): void
    {
        $steps = $this->steps();
        $this->wait(1.0);
        $steps->enter(RequestStep::Middlewares);
        $this->wait(20.0);
        $steps->enter(RequestStep::Action);
        $this->wait(300.0);
        $steps->enter(RequestStep::Middlewares);
        $this->wait(4.5);
        $steps->record();

        self::assertSame([
            'step.route_ms' => 1.0,
            'step.middlewares_ms' => 24.5,
            'step.action_ms' => 300.0,
        ], $steps->fields());
        self::assertSame(325.5, $steps->milliseconds());
    }

    #[TestDox('Gives $count durations for a request of $milliseconds ms')]
    #[TestWith([499.9, 0])]
    #[TestWith([500.0, 1])]
    public function testGivesTheStepsOfASlowRequestOnly(float $milliseconds, int $count): void
    {
        $steps = $this->steps();
        $this->wait($milliseconds);
        $steps->record();

        self::assertCount($count, $steps->slowFields());
    }

    public function testFollowsTheRealTime(): void
    {
        $steps = Steps::ofARequest();
        usleep(2_000);
        $steps->record();

        self::assertGreaterThanOrEqual(2.0, $steps->milliseconds());
    }

    public function testCountsTheWaitBeforeAThreadTookTheRequest(): void
    {
        $steps = Steps::ofARequest(waiting: 3_000_000_000);
        $steps->record();

        self::assertSame(3_000.0, $steps->fields()['step.queue_ms'] ?? null);
        self::assertGreaterThanOrEqual(3.0, $steps->seconds());
    }

    public function testStartsWithTheLogs(): void
    {
        $steps = Steps::ofAStart();
        $steps->enter(StartStep::Settings);
        $steps->record();

        self::assertSame(['step.logs_ms', 'step.settings_ms'], array_keys($steps->fields()));
    }

    private function steps(): Steps
    {
        return new Steps(RequestStep::Route, fn(): int => $this->now);
    }

    private function wait(float $milliseconds): void
    {
        $this->now += (int) round($milliseconds * 1_000_000);
    }
}
