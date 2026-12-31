<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Push;

use LogicException;
use Orbel\Notifications\Push\PushCompanies;
use Orbel\Tests\Notifications\Bakery\AlphaPush;
use Orbel\Tests\Notifications\Bakery\BetaPush;
use PHPUnit\Framework\TestCase;

final class PushCompaniesTest extends TestCase
{
    public function testNamesEachCompanyAfterItsClass(): void
    {
        $companies = PushCompanies::of([AlphaPush::class, BetaPush::class]);

        self::assertSame(['alpha' => AlphaPush::class, 'beta' => BetaPush::class], $companies->byName);
    }

    public function testChoosesTheCompanyThatADeviceNames(): void
    {
        $companies = PushCompanies::of([AlphaPush::class, BetaPush::class]);

        self::assertSame(['beta', null, null], array_map($companies->chosenBy(...), ['beta', 'gamma', null]));
    }

    public function testChoosesTheOnlyCompany(): void
    {
        $companies = PushCompanies::of([AlphaPush::class]);

        self::assertSame(['alpha', null], array_map($companies->chosenBy(...), [null, 'beta']));
    }

    public function testRefusesTwoCompaniesWithTheSameName(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('have the same name for the devices: alpha, alpha.');

        PushCompanies::of([AlphaPush::class, AlphaPush::class]);
    }
}
