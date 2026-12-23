<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Nyholm\Psr7\ServerRequest;
use Orbel\Http\TraceId;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TraceIdTest extends TestCase
{
    private const string TRACE = '4bf92f3577b34da6a3ce929d0e0e4736';

    #[TestWith(['00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01'])]
    #[TestWith(['cc-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-00'])]
    #[TestWith(['cc-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01-what-comes-next'])]
    public function testATraceIsReadFromItsParent(string $header): void
    {
        self::assertSame(self::TRACE, TraceId::from(self::request($header))?->value);
    }

    #[TestWith([''])]
    #[TestWith(['ff-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01'])]
    #[TestWith(['00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01-more'])]
    #[TestWith(['cc-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01.more'])]
    #[TestWith(['00-00000000000000000000000000000000-00f067aa0ba902b7-01'])]
    #[TestWith(['00-4bf92f3577b34da6a3ce929d0e0e4736-0000000000000000-01'])]
    #[TestWith(['00-4BF92F3577B34DA6A3CE929D0E0E4736-00f067aa0ba902b7-01'])]
    #[TestWith(['00-4bf92f3577b34da6a3ce929d0e0e473-00f067aa0ba902b7-01'])]
    #[TestWith(['x00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01'])]
    public function testAnythingElseIsNoTrace(string $header): void
    {
        self::assertNull(TraceId::from(self::request($header)));
    }

    private static function request(string $header): ServerRequest
    {
        return new ServerRequest('GET', '/', ['traceparent' => $header]);
    }
}
