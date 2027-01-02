<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Message;

use Orbel\Http\Message\Body;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

final class BodyTest extends TestCase
{
    public function testReads50000ValuesInTheUsualSize(): void
    {
        self::assertCount(49_998, (array) (self::read(49_998)->numbers ?? null));
    }

    public function testRefusesOneMoreValueAsABodyThatIsTooLarge(): void
    {
        try {
            self::read(49_999);
            self::fail('It is read.');
        } catch (Problem $refusal) {
            self::assertSame('too_large', $refusal->errorCode);
        }
    }

    public function testReadsMoreValuesWhenTheRouteAcceptsMore(): void
    {
        self::assertCount(60_000, (array) (self::read(60_000, megabytes: 2)->numbers ?? null));
    }

    #[TestWith([64, ']'], 'one level too many')]
    #[TestWith([1, ''], 'not JSON')]
    public function testSaysFirstThatABodyHasTooManyValues(int $levels, string $end): void
    {
        $json = '{"a":' . str_repeat('[', $levels) . str_repeat('1,', 60_000) . '1' . str_repeat($end, $levels) . '}';
        $headers = ['content-type' => 'application/json'];

        try {
            Body::read(new Request('POST', '/v1/books', $headers, IncomingBody::of($json)), 1_048_576);
            self::fail('It is read.');
        } catch (Problem $refusal) {
            self::assertSame('too_large', $refusal->errorCode);
        }
    }

    /** The object and the list are two values too. */
    private static function read(int $numbers, int $megabytes = 1): stdClass
    {
        $json = '{"numbers":[' . implode(',', array_fill(0, $numbers, '1')) . ']}';
        $request = new Request('POST', '/v1/books', ['content-type' => 'application/json'], IncomingBody::of($json));

        return Body::read($request, $megabytes << 20);
    }
}
