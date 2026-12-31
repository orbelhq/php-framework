<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\JobCalls;
use Orbel\Http\Client\ServiceChoices;
use PHPUnit\Framework\TestCase;

final class ServiceChoicesTest extends TestCase
{
    public function testFindsWhatAnEarlierTryCalled(): void
    {
        $choices = self::choices();

        $found = $choices->during(
            [2 => 'Beta'],
            self::keepsNothing(...),
            static fn(): array => [$choices->serviceOf($choices->begin()), $choices->serviceOf($choices->begin())],
        );

        self::assertSame(['', 'Beta'], $found);
    }

    public function testKeepsEachChange(): void
    {
        $choices = self::choices();
        $kept = [];
        $keep = static function (array $services) use (&$kept): void {
            $kept[] = $services;
        };

        $choices->during([], $keep, static function () use ($choices): void {
            $choices->note(1, 'Alpha');
            $choices->note(2, 'Alpha');
            $choices->note(2, 'Beta');
            $choices->forget(1);
        });

        self::assertEquals(
            [[1 => 'Alpha'], [1 => 'Alpha', 2 => 'Alpha'], [1 => 'Alpha', 2 => 'Beta'], [2 => 'Beta']],
            $kept,
        );
    }

    public function testDoesAPartOnceInAllTheTriesOfAJob(): void
    {
        $choices = self::choices();
        $done = [];
        $keep = static function (array $services) use (&$kept): void {
            $kept = $services;
        };
        $phone = static function () use ($choices, &$done): void {
            $choices->once('phone', static function () use (&$done): void {
                $done[] = 'phone';
            });
        };

        $choices->during([], $keep, $phone);
        self::assertSame(['phone' => 'done'], $kept);
        $choices->during($kept, $keep, $phone);

        self::assertSame(['phone'], $done);
    }

    public function testRemembersNothingOutsideOfAJob(): void
    {
        $choices = self::choices();
        $choices->during([1 => 'Alpha'], self::keepsNothing(...), static fn(): null => null);

        $choices->note(1, 'Beta');

        self::assertSame('', $choices->serviceOf(1));
    }

    private static function choices(): ServiceChoices
    {
        return new ServiceChoices(new JobCalls(), static fn(): int => 1);
    }

    private static function keepsNothing(): void {}
}
