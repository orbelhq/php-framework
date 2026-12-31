<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Reader;

use Orbel\Http\Message\JsonBody;
use Orbel\Tests\Validation\Visits\EmailAddress;
use Orbel\Tests\Validation\Visits\PhoneNumber;
use Orbel\Tests\Validation\Visits\PlanVisitInput;
use Orbel\Tests\Validation\Visits\VisitKind;
use Orbel\Validation\Fault;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Reader\TypeReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ObjectReaderTest extends TestCase
{
    private const string LEAST = '"startsAt": "2027-01-05T10:00:00+01:00", "phones": ["+33612345678"]';

    public function testFillsTheInputWithTypedValues(): void
    {
        $simple = '"note": "Zoé", "guests": 3, "isUrgent": true, "kind": "sale", "language": "en"';
        $objects = '"email": "ada@example.com", "period": {"firstHour": 9, "lastHour": 10}';
        $input = self::read('{' . self::LEAST . ", {$simple}, {$objects}}");

        self::assertSame('2027-01-05T09:00:00+00:00', $input->startsAt->format('c'));
        self::assertEquals([new PhoneNumber('+33612345678')], $input->phones);
        self::assertEquals(new EmailAddress('ada@example.com'), $input->email);
        self::assertSame(['Zoé', 3, true], [$input->note, $input->guests, $input->isUrgent]);
        self::assertSame([VisitKind::Sale, 'en'], [$input->kind, $input->language]);
        self::assertSame([9, 10], [$input->period?->firstHour, $input->period?->lastHour]);
    }

    public function testReadsAValueWithOneFieldWithoutAnObject(): void
    {
        self::assertSame(2, self::read('{' . self::LEAST . ', "seats": 2}')->seats?->value);
    }

    public function testReadsANumberFromAText(): void
    {
        self::assertSame('1.25', self::read('{' . self::LEAST . ', "luggage": "1.250"}')->luggage?->kilograms->value);
    }

    public function testLetsTheProjectReadANumberInAText(): void
    {
        self::assertSame('0.2', self::read('{' . self::LEAST . ', "discount": "20"}')->discount?->rate->value);
    }

    public function testKeepsTheDefaultOfAnAbsentField(): void
    {
        $input = self::read('{' . self::LEAST . '}');

        self::assertSame([null, null, 1, false], [$input->email, $input->note, $input->guests, $input->isUrgent]);
    }

    public function testNamesEveryWrongFieldAtOnce(): void
    {
        $faults = self::faults('{"phones": ["+33612345678", "06"], "email": "ada", "note": "", "color": "red"}');

        $expected = [
            'startsAt required',
            'phones.1 phone_number_invalid',
            'email invalid_email',
            'note wrong_length',
            'color unknown_field',
        ];
        self::assertSame($expected, self::summary($faults));
        self::assertSame(['min' => 1, 'max' => 20], $faults[3]->limits ?? null);
        self::assertSame('A phone number starts with + and the country code.', $faults[1]->message ?? null);
    }

    #[TestWith(['"2"', 'seats wrong_type'], 'a number in a text')]
    #[TestWith(['{"value": 2}', 'seats wrong_type'], 'an object for one field')]
    #[TestWith(['3', 'seats seats_odd'], 'what the project refuses')]
    public function testRefusesAWrongValueOfTheProject(string $sent, string $expected): void
    {
        $this->testRefusesAWrongField("\"seats\": {$sent}", $expected);
    }

    #[TestWith(['1.25', 'luggage wrong_type'], 'a number of JSON')]
    #[TestWith(['"1,25"', 'luggage invalid_decimal'], 'a comma')]
    #[TestWith(['"-1"', 'luggage weight_negative'], 'what the project refuses')]
    public function testRefusesAWrongNumber(string $sent, string $expected): void
    {
        $this->testRefusesAWrongField("\"luggage\": {$sent}", $expected);
    }

    public function testRefusesATextThatTheProjectReadsAsANumber(): void
    {
        $this->testRefusesAWrongField('"discount": "ten"', 'discount invalid_decimal');
    }

    #[DataProvider('wrongFields')]
    public function testRefusesAWrongField(string $field, string $expected): void
    {
        $faults = self::faults('{' . self::LEAST . ', ' . $field . '}');

        self::assertSame([$expected], self::summary($faults));
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrongFields(): iterable
    {
        yield 'null' => ['"note": null', 'note wrong_type'];
        yield 'a number for a text' => ['"note": 1', 'note wrong_type'];
        yield 'a zero byte' => ['"note": "a\u0000b"', 'note wrong_format'];
        yield 'one character too many' => ['"note": "' . str_repeat('é', 21) . '"', 'note wrong_length'];
        yield 'a text for a number' => ['"guests": "3"', 'guests wrong_type'];
        yield 'a number with a point' => ['"guests": 3.0', 'guests wrong_type'];
        yield 'a number that does not fit' => ['"guests": 99999999999999999999', 'guests wrong_type'];
        yield 'a number below' => ['"guests": 0', 'guests out_of_range'];
        yield 'a number above' => ['"guests": 51', 'guests out_of_range'];
        yield 'a text for a boolean' => ['"isUrgent": "true"', 'isUrgent wrong_type'];
        yield 'an unknown case' => ['"kind": "gift"', 'kind unknown_choice'];
        yield 'another case of the letters' => ['"kind": "Rent"', 'kind unknown_choice'];
        yield 'an unknown text' => ['"language": "de"', 'language unknown_choice'];
        yield 'the name in capitals' => ['"Note": "a"', 'Note unknown_field'];
        yield 'a list for an object' => ['"period": []', 'period wrong_type'];
        yield 'a field of an object' => ['"period": {"firstHour": 9}', 'period.lastHour required'];
        $period = '"period": {"firstHour": 9, "lastHour": 10, "0": 1}';
        yield 'an unknown field of an object' => [$period, 'period.0 unknown_field'];
        yield 'what an object refuses' => ['"period": {"firstHour": 9, "lastHour": 9}', 'period period_empty'];
    }

    #[TestWith(['"guests": 1'], 'the smallest number')]
    #[TestWith(['"guests": 50'], 'the largest number')]
    #[TestWith(['"note": "é"'], 'the shortest text')]
    #[TestWith(['"note": "éééééééééééééééééééé"'], 'the longest text')]
    public function testAcceptsTheEndsOfALimit(string $field): void
    {
        self::assertSame([], self::summary(self::allFaults('{' . self::LEAST . ', ' . $field . '}')));
    }

    #[TestWith(['2027-01-05T09:00:00.1Z', '100000'], 'one decimal')]
    #[TestWith(['2027-01-05T09:00:00.123456789Z', '123456'], 'the nanoseconds of another language')]
    public function testReadsAFractionOfASecond(string $time, string $expected): void
    {
        $input = self::read('{"startsAt": "' . $time . '", "phones": ["+33612345678"]}');

        self::assertSame($expected, $input->startsAt->format('u'));
    }

    public function testNeverRoundsUpToTheNextSecond(): void
    {
        $time = '2027-01-05T09:00:00.' . str_repeat('9', 20) . 'Z';
        $input = self::read('{"startsAt": "' . $time . '", "phones": ["+33612345678"]}');

        self::assertSame('00.999999', $input->startsAt->format('s.u'));
    }

    public function testSaysWhatAChoiceAccepts(): void
    {
        $faults = self::faults('{' . self::LEAST . ', "kind": "gift", "guests": 51}');

        self::assertEquals(
            [['min' => 1, 'max' => 50], ['choices' => ['rent', 'sale']]],
            [$faults[0]->limits ?? null, $faults[1]->limits ?? null],
        );
    }

    public function testRefusesANumberForATime(): void
    {
        $faults = self::faults('{"startsAt": 1798966800, "phones": ["+33612345678"]}');

        self::assertSame(['wrong_type'], array_column($faults, 'code'));
    }

    #[DataProvider('wrongTimes')]
    public function testRefusesAWrongTime(string $time): void
    {
        $faults = self::faults('{"startsAt": "' . $time . '", "phones": ["+33612345678"]}');

        self::assertSame(['invalid_date'], array_column($faults, 'code'));
    }

    /** @return iterable<string, array{string}> */
    public static function wrongTimes(): iterable
    {
        yield 'without a zone' => ['2027-01-05T09:00:00'];
        yield 'a day that does not exist' => ['2027-02-29T09:00:00Z'];
        yield 'an hour that does not exist' => ['2027-01-05T24:00:00Z'];
        yield 'a space' => ['2027-01-05 09:00:00Z'];
        yield 'words' => ['tomorrow'];
        yield 'a year after 9999 in UTC' => ['9999-12-31T23:59:59-01:00'];
        yield 'a year before 1 in UTC' => ['0001-01-01T00:00:00+01:00'];
    }

    #[DataProvider('wrongLists')]
    public function testRefusesAWrongList(string $phones, string $code): void
    {
        $faults = self::faults('{"startsAt": "2027-01-05T09:00:00Z", "phones": ' . $phones . '}');

        self::assertSame([$code], array_column($faults, 'code'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrongLists(): iterable
    {
        yield 'an object' => ['{"0": "+33612345678"}', 'wrong_type'];
        yield 'empty' => ['[]', 'wrong_length'];
        $phone = '"+33612345678"';
        yield 'one item too many' => ["[{$phone}, {$phone}, {$phone}, {$phone}]", 'wrong_length'];
    }

    public function testNamesAHundredFieldsAtMost(): void
    {
        $fields = array_map(static fn(int $number): string => "\"f{$number}\": 1", range(1, 150));

        self::assertCount(100, self::faults('{' . self::LEAST . ', ' . implode(', ', $fields) . '}'));
    }

    private static function read(string $json): PlanVisitInput
    {
        $faults = new Faults();
        $input = new TypeReader()->object(PlanVisitInput::class)->read(JsonBody::read($json), new FieldPath($faults));
        self::assertSame([], $faults->all);
        self::assertInstanceOf(PlanVisitInput::class, $input);

        return $input;
    }

    /** @return list<Fault> */
    private static function faults(string $json): array
    {
        $faults = self::allFaults($json);
        self::assertNotSame([], $faults);

        return $faults;
    }

    /** @return list<Fault> */
    private static function allFaults(string $json): array
    {
        $faults = new Faults();
        $input = new TypeReader()->object(PlanVisitInput::class)->read(JsonBody::read($json), new FieldPath($faults));
        self::assertSame($faults->all === [], $input !== null);

        return $faults->all;
    }

    /**
     * @param list<Fault> $faults
     * @return list<string>
     */
    private static function summary(array $faults): array
    {
        return array_map(static fn(Fault $fault): string => "{$fault->field} {$fault->code}", $faults);
    }
}
