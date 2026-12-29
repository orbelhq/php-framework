<?php

declare(strict_types=1);

namespace Orbel\Tests\Http;

use Orbel\Http\ExceptionMapper;
use Orbel\Number\InvalidNumber;
use Orbel\Tests\Domain\Parcels\CountryCodeInvalid;
use Orbel\Tests\Domain\Parcels\ParcelLost;
use Orbel\Tests\Domain\Parcels\ParcelNotFound;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class ExceptionMapperTest extends TestCase
{
    #[DataProvider('refusals')]
    public function testGivesAStatusAndACodeToARefusal(Throwable $error, int $status, string $code): void
    {
        $problem = ExceptionMapper::of($error);

        self::assertSame([$status, $code], [$problem?->response()->status, $problem?->errorCode]);
    }

    /** @return iterable<string, array{Throwable, int, string}> */
    public static function refusals(): iterable
    {
        yield 'a missing thing' => [new ParcelNotFound(), 404, 'parcel_not_found'];
        yield 'a conflict' => [new ParcelLost(), 409, 'parcel_lost'];
        yield 'a wrong value' => [new CountryCodeInvalid(), 422, 'country_code_invalid'];
        yield 'a number that is too large' => [new InvalidNumber(), 422, 'invalid_number'];
    }

    public function testLeavesAnErrorThatNobodyExpected(): void
    {
        self::assertNull(ExceptionMapper::of(new RuntimeException('The disk is full.')));
    }
}
