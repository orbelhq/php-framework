<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Nyholm\Psr7\Response;
use Orbel\Http\ResponseEmitter;
use Orbel\Tests\Fixtures\Sapi;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ResponseEmitterTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testItSendsTheStatusLineEachHeaderValueAndTheBody(): void
    {
        require dirname(__DIR__, 2) . '/Fixtures/Overrides/sapi.php';
        $response = new Response(201, ['Vary' => ['Accept', 'Origin'], 'Content-Type' => 'application/json'], '{}');
        $response->getBody()->getContents();

        $this->expectOutputString('{}');
        (new ResponseEmitter())->emit($response);

        self::assertSame(
            [
                ['HTTP/1.1 201 Created', true, 201],
                ['Vary: Accept', false, 0],
                ['Vary: Origin', false, 0],
                ['Content-Type: application/json', false, 0],
            ],
            Sapi::$headers,
        );
    }
}
