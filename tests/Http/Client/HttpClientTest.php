<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use LogicException;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class HttpClientTest extends TestCase
{
    private const string TRACE = '00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-00';

    #[TestDox('Says that a service that answers $status did nothing')]
    #[TestWith([401])]
    #[TestWith([402])]
    #[TestWith([403])]
    #[TestWith([429])]
    #[TestWith([503])]
    public function testSaysThatAServiceDidNothing(int $status): void
    {
        try {
            Service::request()->post(Service::url("/status/{$status}"));
            self::fail('Nothing is thrown.');
        } catch (ServiceUnavailable $error) {
            self::assertSame(Service::address() . " answered {$status}.", $error->getMessage());
            self::assertSame($status, $error->response?->status);
        }
    }

    #[TestDox('Says that a service that answers $status failed')]
    #[TestWith([302])]
    #[TestWith([400])]
    #[TestWith([404])]
    #[TestWith([409])]
    #[TestWith([422])]
    #[TestWith([500])]
    #[TestWith([502])]
    #[TestWith([504])]
    public function testSaysThatAServiceFailed(int $status): void
    {
        try {
            Service::request()->post(Service::url("/status/{$status}"));
            self::fail('Nothing is thrown.');
        } catch (ServiceFailed $error) {
            self::assertSame(Service::address() . " answered {$status}.", $error->getMessage());
            self::assertSame($status, $error->response?->status);
        }
    }

    public function testNeverFollowsARedirection(): void
    {
        $this->expectException(ServiceFailed::class);
        $this->expectExceptionMessage('answered 307.');

        Service::request()->get(Service::url('/moved'));
    }

    public function testCallsNothingDuringATransaction(): void
    {
        $request = new HttpRequest(Service::client(isInTransaction: static fn(): bool => true));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A transaction does not wait for a service.');

        $request->get(Service::url());
    }

    public function testPassesTheTraceOn(): void
    {
        $response = new HttpRequest(Service::client(trace: self::TRACE))->get(Service::url());

        self::assertSame(self::TRACE, Service::headers($response)['traceparent'] ?? '');
        self::assertArrayNotHasKey('traceparent', Service::headers(Service::request()->get(Service::url())));
    }
}
