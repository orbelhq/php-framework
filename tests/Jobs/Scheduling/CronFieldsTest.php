<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use Orbel\Jobs\Scheduling\CronFields;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CronFieldsTest extends TestCase
{
    #[TestDox('Accepts $fields')]
    #[TestWith(['* * * * *'])]
    #[TestWith(['0 0 1 1 0'])]
    #[TestWith(['59 23 31 12 7'])]
    #[TestWith(['1,15-20,*/30 1-23/2 * * 1-5'])]
    public function testAcceptsNumbersListsRangesAndSteps(string $fields): void
    {
        self::assertTrue(CronFields::areValid($fields));
    }

    public function testRefusesFieldsThatTheTableCannotHold(): void
    {
        self::assertTrue(CronFields::areValid('1' . str_repeat(',10', 63) . ',7 * * * *'));
        self::assertFalse(CronFields::areValid('1' . str_repeat(',10', 63) . ',11 * * * *'));
    }

    #[TestDox('Refuses $fields')]
    #[TestWith(['60 * * * *'])]
    #[TestWith(['* 24 * * *'])]
    #[TestWith(['* * 0 * *'])]
    #[TestWith(['* * * 13 *'])]
    #[TestWith(['* * * * 8'])]
    #[TestWith(['* 22-6 * * *'], 'a range that goes back')]
    #[TestWith(['*/60 * * * *'], 'a step greater than its field')]
    #[TestWith(['*/0 * * * *'], 'a step that goes nowhere')]
    #[TestWith(['0 8 * *'], 'four fields')]
    #[TestWith(['0 8 * * 1 2026'], 'six fields')]
    #[TestWith(['0  8 * * 1'], 'two spaces')]
    #[TestWith(['1, * * * *'], 'a list without its end')]
    #[TestWith(['@daily'], 'a word')]
    #[TestWith(['0 8 L * *'], 'a letter')]
    #[TestWith(["0 8 * * 1\n"], 'a new line')]
    public function testRefusesTheRest(string $fields): void
    {
        self::assertFalse(CronFields::areValid($fields));
    }
}
