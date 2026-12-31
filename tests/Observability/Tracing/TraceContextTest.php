<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Tracing;

use Orbel\Observability\Log;
use Orbel\Observability\Tracing\TraceContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TraceContextTest extends TestCase
{
    private const string ID = '4bf92f3577b34da6a3ce929d0e0e4736';

    private const string SPAN = '00f067aa0ba902b7';

    #[DataProvider('validParents')]
    public function testGoesOnWithAValidTrace(string $traceparent): void
    {
        $fields = TraceContext::from($traceparent)->fields();

        self::assertSame(self::ID, $fields['trace_id']);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{16}\z/', $fields['span_id']);
        self::assertNotSame(self::SPAN, $fields['span_id']);
    }

    /** @return iterable<string, array{string}> */
    public static function validParents(): iterable
    {
        yield 'version 00' => ['00-' . self::ID . '-' . self::SPAN . '-01'];
        yield 'a later version' => ['01-' . self::ID . '-' . self::SPAN . '-01'];
        yield 'a later version with more parts' => ['01-' . self::ID . '-' . self::SPAN . '-01-more'];
    }

    #[DataProvider('invalidParents')]
    public function testStartsANewTraceInsteadOfAnInvalidOne(string $traceparent): void
    {
        $id = TraceContext::from($traceparent)->fields()['trace_id'];

        self::assertMatchesRegularExpression('/\A(?!0{32})[0-9a-f]{32}\z/', $id);
        self::assertNotSame(self::ID, $id);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidParents(): iterable
    {
        yield 'none' => [''];
        yield 'capitals' => ['00-' . strtoupper(self::ID) . '-' . self::SPAN . '-01'];
        yield 'a trace of zeros' => ['00-' . str_repeat('0', 32) . '-' . self::SPAN . '-01'];
        yield 'a span of zeros' => ['00-' . self::ID . '-' . str_repeat('0', 16) . '-01'];
        yield 'version ff' => ['ff-' . self::ID . '-' . self::SPAN . '-01'];
        yield 'version 00 with more parts' => ['00-' . self::ID . '-' . self::SPAN . '-01-more'];
        yield 'without flags' => ['00-' . self::ID . '-' . self::SPAN];
        yield 'a line after' => ['00-' . self::ID . '-' . self::SPAN . "-01\n"];
    }

    public function testNeverPassesOnThatTheClientAsksForARecording(): void
    {
        $fields = TraceContext::from('00-' . self::ID . '-' . self::SPAN . '-01')->fields();

        $passedOn = Log::withContext($fields, Log::traceparent(...));

        self::assertSame('00-' . self::ID . "-{$fields['span_id']}-00", $passedOn);
    }

    public function testPassesNothingOnOutsideOfARequest(): void
    {
        self::assertSame('', Log::traceparent());
    }
}
