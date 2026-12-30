<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Tests\Http\Client\Parcels\ParcelResponse;
use Orbel\Tests\Http\Client\Parcels\Quote;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AnswerReaderTest extends TestCase
{
    private const string TWO_FAULTS = 'trackingNumber wrong_type, lastStop.cityName required';

    #[TestWith(['{"trackingNumber":"AB1","lastStop":{"cityName":"Lyon"}}'], 'the names of the class')]
    #[TestWith(['{"tracking_number":"AB1","last_stop":{"city_name":"Lyon"}}'], 'the names of many services')]
    #[TestWith(['{"trackingNumber":"AB1","tracking_number":7,"lastStop":{"cityName":"Lyon"}}'], 'both')]
    #[TestWith(['{"trackingNumber":"AB1","new":1,"lastStop":{"cityName":"Lyon","new":2}}'], 'a field that is new')]
    public function testReadsAnObject(string $body): void
    {
        $parcel = new HttpResponse(200, $body)->read(ParcelResponse::class);

        self::assertSame('AB1', $parcel->trackingNumber);
        self::assertSame(['Lyon', null], [$parcel->lastStop?->cityName, $parcel->lastStop?->contact]);
    }

    public function testReadsANameWithOneLetterAlone(): void
    {
        $body = '{"tracking_number":"AB1","has_a_phone":"yes"}';

        self::assertSame('yes', new HttpResponse(200, $body)->read(ParcelResponse::class)->hasAPhone);
    }

    public function testKeepsTheDefaultOfAFieldThatTheServiceDoesNotSend(): void
    {
        self::assertNull(new HttpResponse(200, '{"trackingNumber":"AB1"}')->read(ParcelResponse::class)->lastStop);
    }

    #[TestWith(['{}', 'trackingNumber required'], 'a missing field')]
    #[TestWith(['{"tracking_number":7,"last_stop":{}}', self::TWO_FAULTS], 'two')]
    #[TestWith(['[]', 'wrong_type'], 'a list')]
    #[TestWith(['7', 'wrong_type'], 'a number')]
    public function testSaysWhichFieldIsWrong(string $body, string $wrong): void
    {
        $response = new HttpResponse(200, $body);

        $error = self::failureOf(static fn(): object => $response->read(ParcelResponse::class));

        self::assertSame('The answer is not a ' . ParcelResponse::class . ": {$wrong}.", $error->getMessage());
        self::assertSame($response, $error->response);
    }

    public function testNeverRepeatsAValueInItsError(): void
    {
        $body = '{"trackingNumber":"AB1","lastStop":{"cityName":"Lyon","contact":"ada at example"}}';

        $error = self::failureOf(static fn(): object => new HttpResponse(200, $body)->read(ParcelResponse::class));

        self::assertStringNotContainsString('ada', $error->getMessage());
    }

    /** PHP keeps the values that each function received. */
    public function testNeverKeepsTheAnswerInTheTraceOfItsError(): void
    {
        $response = new HttpResponse(200, '"ada@example.com"');
        $before = ini_set('zend.exception_ignore_args', '0');

        $error = self::failureOf(static fn(): object => $response->read(ParcelResponse::class));

        ini_set('zend.exception_ignore_args', (string) $before);
        self::assertStringContainsString('SensitiveParameterValue', $error->getTraceAsString());
        self::assertStringNotContainsString('ada', $error->getTraceAsString());
    }

    public function testReadsAList(): void
    {
        $body = '[{"trackingNumber":"AB1"},{"tracking_number":"AB2"}]';

        $parcels = new HttpResponse(200, $body)->readList(ParcelResponse::class);

        self::assertSame(['AB1', 'AB2'], array_column($parcels, 'trackingNumber'));
    }

    #[TestWith(['{"items":[]}', 'The answer of the service is not a list.'], 'an object')]
    #[TestWith(['[{"trackingNumber":"AB1"},{}]', '1.trackingNumber required'], 'a wrong item')]
    public function testSaysWhatIsWrongInAList(string $body, string $says): void
    {
        $response = new HttpResponse(200, $body);

        $error = self::failureOf(static fn(): array => $response->readList(ParcelResponse::class));

        self::assertStringContainsString($says, $error->getMessage());
        self::assertSame($response, $error->response);
    }

    public function testSaysThatAPageIsNotJson(): void
    {
        $error = self::failureOf(
            static fn(): object => new HttpResponse(200, '<html>')->read(ParcelResponse::class),
        );

        self::assertSame('The answer of the service is not JSON.', $error->getMessage());
    }

    #[TestDox('Reads $sent as $value')]
    #[TestWith(['12.50', '12.5'])]
    #[TestWith(['0.1234567890123456789', '0.1234567890123456789'])]
    #[TestWith(['7', '7'])]
    #[TestWith(['"12.50"', '12.5'])]
    public function testKeepsAllTheDigitsOfANumber(string $sent, string $value): void
    {
        $prices = new HttpResponse(200, "{\"prices\":[{$sent}]}")->read(Quote::class)->prices;

        self::assertSame([$value], array_column($prices, 'value'));
    }

    public function testReadsTheNumberOfAnObjectOfTheProject(): void
    {
        $quote = new HttpResponse(200, '{"prices":[],"weight":0.75}')->read(Quote::class);

        self::assertSame('0.75', $quote->weight?->kilograms->value);
    }

    public function testReadsAListOfAnySize(): void
    {
        $prices = json_encode(range(1, 1_001), JSON_THROW_ON_ERROR);

        self::assertCount(1_001, new HttpResponse(200, "{\"prices\":{$prices}}")->read(Quote::class)->prices);
    }

    public function testGivesTheDefaultOfAnOptionalFieldThatIsNull(): void
    {
        $quote = new HttpResponse(200, '{"prices":[],"days":null,"label":null}')->read(Quote::class);

        self::assertSame([1, 'standard'], [$quote->days, $quote->label]);
    }

    #[TestWith(['{"prices":null}', 'prices required'], 'nothing in a required field')]
    #[TestWith(['{"prices":[1e3]}', 'prices.0 invalid_decimal'], 'a power')]
    #[TestWith(['{"prices":[true]}', 'prices.0 wrong_type'], 'not a number')]
    #[TestWith(['{"prices":[],"days":1.0}', 'days wrong_type'], 'a point in a whole number')]
    #[TestWith(['{"prices":[],"label":1.5}', 'label wrong_type'], 'a number in a text')]
    public function testRefusesAValueOfAnotherType(string $body, string $wrong): void
    {
        $error = self::failureOf(static fn(): object => new HttpResponse(200, $body)->read(Quote::class));

        self::assertStringEndsWith(": {$wrong}.", $error->getMessage());
    }

    /** @param Closure(): mixed $read */
    private static function failureOf(Closure $read): ServiceFailed
    {
        $error = Answers::failureOf($read);

        return $error instanceof ServiceFailed ? $error : self::fail('The service is unavailable.');
    }
}
