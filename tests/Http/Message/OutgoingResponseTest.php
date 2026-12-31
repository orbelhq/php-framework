<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Message;

use LogicException;
use Orbel\Http\Message\OutgoingResponse;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OutgoingResponseTest extends TestCase
{
    public function testReceivesAnotherHeader(): void
    {
        $response = new OutgoingResponse(200, '{}', ['Content-Type' => 'application/json'], '')
            ->withHeader('X-Shop', 'Paris');

        self::assertSame(['Content-Type' => 'application/json', 'X-Shop' => 'Paris'], $response->headers);
    }

    #[TestWith(['x-shop', 'Rome', 'the answer already has it'], 'one that another middleware added')]
    #[TestWith(["X-Shop\r\nX-Other", 'Rome', 'is not a header'], 'two headers in a name')]
    #[TestWith(['X-Town', "Rome\r\nX-Other: yes", 'not visible ASCII'], 'two headers in a value')]
    public function testRefusesAWrongHeader(string $name, string $value, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        new OutgoingResponse(200, headers: ['X-Shop' => 'Paris'])->withHeader($name, $value);
    }

    #[TestWith(['Access-Control-Allow-Credentials'])]
    #[TestWith(['Access-Control-Allow-Headers'])]
    #[TestWith(['Access-Control-Allow-Methods'])]
    #[TestWith(['Access-Control-Allow-Origin'])]
    #[TestWith(['Access-Control-Expose-Headers'])]
    #[TestWith(['Access-Control-Max-Age'])]
    #[TestWith(['Allow'])]
    #[TestWith(['Cache-Control'])]
    #[TestWith(['Connection'])]
    #[TestWith(['Content-Encoding'])]
    #[TestWith(['Content-Length'])]
    #[TestWith(['Content-Range'])]
    #[TestWith(['Content-Type'])]
    #[TestWith(['Date'])]
    #[TestWith(['Deprecation'])]
    #[TestWith(['ETag'])]
    #[TestWith(['Keep-Alive'])]
    #[TestWith(['Location'])]
    #[TestWith(['RateLimit'])]
    #[TestWith(['RateLimit-Policy'])]
    #[TestWith(['Retry-After'])]
    #[TestWith(['Strict-Transport-Security'])]
    #[TestWith(['Sunset'])]
    #[TestWith(['Trailer'])]
    #[TestWith(['Transfer-Encoding'])]
    #[TestWith(['Upgrade'])]
    #[TestWith(['WWW-Authenticate'])]
    #[TestWith(['X-Content-Type-Options'])]
    #[TestWith(['X-Request-Id'])]
    #[TestDox('Keeps $name for the core')]
    public function testKeepsAHeaderForTheCore(string $name): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("{$name} belongs to the core");

        new OutgoingResponse(204)->withHeader($name, 'replaced');
    }

    public function testKeepsItsOwnContentWithTheHeadersOfAnother(): void
    {
        $returned = new OutgoingResponse(403, 'no', ['X-Shop' => 'Rome', 'X-Town' => 'Paris']);

        $response = new OutgoingResponse(200, 'yes', ['X-Shop' => 'Paris'])->withHeadersOf($returned);

        self::assertEquals(new OutgoingResponse(200, 'yes', ['X-Shop' => 'Paris', 'X-Town' => 'Paris']), $response);
    }
}
