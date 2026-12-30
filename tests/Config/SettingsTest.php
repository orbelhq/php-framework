<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\Settings;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    public function testGivesTheTextOfASetting(): void
    {
        self::assertSame('/tmp/cache', new Settings(['CACHE_FOLDER' => '/tmp/cache'])->text('CACHE_FOLDER'));
    }

    /** @param array<string, string> $given */
    #[TestWith([[]], 'absent')]
    #[TestWith([['CACHE_FOLDER' => '']], 'empty')]
    public function testNamesTheSettingThatIsMissing(array $given): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('CACHE_FOLDER is missing.');

        new Settings($given)->text('CACHE_FOLDER');
    }

    #[TestWith(['1', 1], 'the smallest')]
    #[TestWith(['5', 5], 'the greatest')]
    public function testGivesAWholeNumberBetweenTwoOthers(string $given, int $attempts): void
    {
        $settings = new Settings(['PAYMENT_ATTEMPTS' => $given]);

        self::assertSame($attempts, $settings->integer('PAYMENT_ATTEMPTS', min: 1, max: 5));
    }

    #[TestWith(['0', 0], 'zero')]
    #[TestWith(['-5', -5], 'less than zero')]
    #[TestWith(['9223372036854775807', PHP_INT_MAX], 'the largest')]
    public function testGivesAnyWholeNumberWithoutALimit(string $given, int $offset): void
    {
        self::assertSame($offset, new Settings(['CLOCK_OFFSET' => $given])->integer('CLOCK_OFFSET'));
    }

    #[TestWith([' 3'], 'a space')]
    #[TestWith(["3\n"], 'a line break')]
    #[TestWith(['+3'], 'a plus')]
    #[TestWith(['03'], 'a zero before')]
    #[TestWith(['-0'], 'minus zero')]
    #[TestWith(['3.0'], 'a decimal')]
    #[TestWith(['1e3'], 'an exponent')]
    #[TestWith(['three'], 'a word')]
    #[TestWith(['9223372036854775808'], 'too large')]
    public function testRefusesWhatIsNotAWholeNumber(string $given): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('CLOCK_OFFSET is wrong. Write a whole number, in digits (P2).');

        new Settings(['CLOCK_OFFSET' => $given])->integer('CLOCK_OFFSET');
    }

    #[TestWith([1, 5, 'from 1 to 5'], 'two limits')]
    #[TestWith([1, null, '1 or more'], 'a smallest one')]
    #[TestWith([null, -1, '-1 or less'], 'a greatest one')]
    public function testSaysWhichNumbersItAccepts(?int $min, ?int $max, string $accepted): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs("ATTEMPTS is wrong. Write a whole number, {$accepted}, in digits (P2).");

        new Settings(['ATTEMPTS' => '0'])->integer('ATTEMPTS', $min, $max);
    }

    public function testRefusesANumberGreaterThanTheGreatest(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Settings(['PAYMENT_ATTEMPTS' => '6'])->integer('PAYMENT_ATTEMPTS', min: 1, max: 5);
    }

    #[TestWith(['true', true], 'yes')]
    #[TestWith(['false', false], 'no')]
    public function testGivesAYesOrANo(string $given, bool $isSandbox): void
    {
        self::assertSame($isSandbox, new Settings(['PAYMENT_SANDBOX' => $given])->boolean('PAYMENT_SANDBOX'));
    }

    #[TestDox('Refuses $given as a yes or a no')]
    #[TestWith(['1'])]
    #[TestWith(['0'])]
    #[TestWith(['yes'])]
    #[TestWith(['True'])]
    #[TestWith(['false '])]
    public function testRefusesAnotherWordThanTrueOrFalse(string $given): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('PAYMENT_SANDBOX is wrong. Write true or false (P2).');

        new Settings(['PAYMENT_SANDBOX' => $given])->boolean('PAYMENT_SANDBOX');
    }

    public function testNeverShowsItsValues(): void
    {
        $shown = new Settings(['CARD_KEY' => 'secret'])->__debugInfo();

        self::assertSame(['given' => '1 settings'], $shown);
    }
}
