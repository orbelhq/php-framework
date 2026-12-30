<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Tests\Http\Client\Parcels\ParcelResponse;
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

    /** @param Closure(): mixed $read */
    private static function failureOf(Closure $read): ServiceFailed
    {
        $error = Answers::failureOf($read);

        return $error instanceof ServiceFailed ? $error : self::fail('The service is unavailable.');
    }
}
