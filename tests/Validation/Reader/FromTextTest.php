<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Reader;

use LogicException;
use Orbel\Http\Message\QueryString;
use Orbel\Tests\Validation\Visits\ListPeriodsInput;
use Orbel\Tests\Validation\Visits\ListVisitsInput;
use Orbel\Tests\Validation\Visits\PlanVisitInput;
use Orbel\Tests\Validation\Visits\VisitFloor;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Reader\TypeReader;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FromTextTest extends TestCase
{
    #[TestWith(['0', 0])]
    #[TestWith(['-12', -12])]
    #[TestWith(['9223372036854775807', PHP_INT_MAX])]
    #[TestWith(['-9223372036854775808', PHP_INT_MIN])]
    public function testReadsAWholeNumber(string $sent, int $expected): void
    {
        self::assertSame($expected, self::read("size={$sent}")?->size);
    }

    #[TestWith(['true', true])]
    #[TestWith(['false', false])]
    public function testReadsABoolean(string $sent, bool $expected): void
    {
        self::assertSame($expected, self::read("isUrgent={$sent}")?->isUrgent);
    }

    public function testReadsAChoiceThatIsANumber(): void
    {
        self::assertSame(VisitFloor::First, self::read('floor=1')?->floor);
    }

    #[TestWith(['size=9223372036854775808'], 'a number that does not fit')]
    #[TestWith(['size=01'], 'a zero before')]
    #[TestWith(['size=-0'], 'a zero with a sign')]
    #[TestWith(['size=1e3'], 'an exponent')]
    #[TestWith(['size=%201'], 'a space')]
    #[TestWith(['size='], 'nothing')]
    #[TestWith(['isUrgent=1'], 'a number for a boolean')]
    #[TestWith(['floor=2'], 'a choice that does not exist')]
    #[TestWith(['size=1&size=2'], 'a name twice')]
    public function testRefusesTheRest(string $query): void
    {
        self::assertNull(self::read($query));
    }

    public function testRefusesAValueWithSeveralFieldsInAnAddressAtTheStart(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ListPeriodsInput::$period');

        new TypeReader(isText: true)->object(ListPeriodsInput::class);
    }

    public function testRefusesAListInAnAddressAtTheStart(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(E2)');

        new TypeReader(isText: true)->object(PlanVisitInput::class);
    }

    #[TestWith(['floor=2', 'unknown_choice'], 'a number that is not there')]
    #[TestWith(['floor=x', 'wrong_type'], 'not a number')]
    public function testSaysWhatIsWrongWithAChoiceOfNumbers(string $query, string $code): void
    {
        $faults = new Faults();

        self::read($query, $faults);

        self::assertSame($code, $faults->all[0]->code ?? null);
    }

    private static function read(string $query, Faults $faults = new Faults()): ?ListVisitsInput
    {
        $reader = new TypeReader(isText: true)->object(ListVisitsInput::class);
        $input = $reader->read(QueryString::read($query), new FieldPath($faults));

        return $input instanceof ListVisitsInput ? $input : null;
    }
}
