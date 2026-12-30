<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\ServiceAddress;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Http\Client\Transfer;
use PHPUnit\Framework\TestCase;

final class TransferTest extends TestCase
{
    private const int MEGABYTE = 1_048_576;

    public function testJoinsTheHeadersOfOneName(): void
    {
        self::assertSame('a, b', self::call(Service::url())->header('X-Shelf'));
    }

    public function testAcceptsOneMegabyte(): void
    {
        $response = self::call(Service::url('/bytes/' . self::MEGABYTE));

        self::assertSame(self::MEGABYTE, strlen($response->body));
    }

    public function testStopsALongerAnswer(): void
    {
        $this->expectException(ServiceFailed::class);
        $this->expectExceptionMessage('answered more than 1 MB.');

        self::call(Service::url('/bytes/' . self::MEGABYTE + 1));
    }

    public function testCallsTheMachineThatWasChecked(): void
    {
        $port = substr((string) strstr(Service::address(), ':'), 1);
        $address = new ServiceAddress("http://nowhere.invalid:{$port}/", "nowhere.invalid:{$port}", ['127.0.0.1']);

        self::assertSame(200, self::send($address)->status);
    }

    public function testIgnoresTheProxyOfTheSystem(): void
    {
        putenv('http_proxy=http://' . Service::closed());

        try {
            self::assertSame(200, self::call(Service::url())->status);
        } finally {
            putenv('http_proxy');
        }
    }

    public function testReachesTheMachineOfAnIpv6Address(): void
    {
        $this->expectException(ServiceUnavailable::class);
        $this->expectExceptionMessageMatches('/connect/');

        self::send(new ServiceAddress('http://[::1]:1/', '[::1]:1', ['::1']));
    }

    public function testSaysThatAClosedServiceDidNothing(): void
    {
        $this->expectException(ServiceUnavailable::class);
        $this->expectExceptionMessage('failed: ');

        self::call('http://' . Service::closed());
    }

    /** It receives the connection, and nobody reads it. */
    public function testDoesNotKnowWhatASilentServiceDid(): void
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($silent);
        $start = hrtime(true);

        try {
            self::call('http://' . stream_socket_get_name($silent, remote: false));
            self::fail('Nothing is thrown.');
        } catch (ServiceFailed) {
            self::assertEqualsWithDelta(300, (hrtime(true) - $start) / 1e6, 250);
        }
    }

    public function testRefusesACertificateThatNobodySigned(): void
    {
        $code = '$key = openssl_pkey_new(); $csr = openssl_csr_new(["commonName" => "localhost"], $key);'
            . 'openssl_x509_export(openssl_csr_sign($csr, null, $key, 1), $certificate);'
            . 'openssl_pkey_export($key, $text);'
            . 'file_put_contents($argv[1], $certificate . $text);'
            . '$tls = stream_context_create(["ssl" => ["local_cert" => $argv[1]]]);'
            . '$server = stream_socket_server("tls://127.0.0.1:0", context: $tls);'
            . 'echo stream_socket_get_name($server, false), "\n"; @stream_socket_accept($server, 5);';
        $file = (string) tempnam(sys_get_temp_dir(), 'tls');
        $server = proc_open([PHP_BINARY, '-r', $code, $file], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($server);
        $address = trim((string) fgets($pipes[1] ?? self::fail()));

        $this->expectException(ServiceUnavailable::class);
        $this->expectExceptionMessageMatches('/certificate/');

        self::call("https://{$address}");
    }

    private static function call(string $url): HttpResponse
    {
        $hosts = [(string) preg_replace('#\Ahttps?://([^/]+).*#', '$1', $url)];

        return self::send(ServiceAddress::of($url, $hosts));
    }

    private static function send(ServiceAddress $address): HttpResponse
    {
        return new Transfer($address, milliseconds: 300)->run(new HttpRequest(Service::client(), 'GET'), '');
    }
}
