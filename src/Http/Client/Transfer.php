<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use CurlHandle;

/**
 * One call on the network, and what comes back.
 *
 * @internal
 */
final class Transfer
{
    private const int BYTES_OF_A_MEGABYTE = 1_048_576;

    private const int SECONDS_TO_CONNECT = 3;

    private const int FIRST_FINAL_STATUS = 200;

    private string $body = '';

    /** @var array<string, string> by name, in lower case */
    private array $headers = [];

    private bool $isAnswered = false;

    /** @param int $end as `hrtime()` says it */
    public function __construct(
        private readonly CheckedAddress $address,
        private readonly int $end,
        private readonly CallOptions $options,
    ) {}

    public function run(HttpRequest $request, string $traceparent): HttpResponse
    {
        $curl = curl_init($this->address->url);
        curl_setopt_array($curl, $this->networkOptions());
        curl_setopt_array($curl, self::requestOptions($request, $traceparent));

        if (curl_exec($curl) === false && !$this->isAnswered) {
            throw $this->failure($curl);
        }

        return new HttpResponse(self::status($curl), $this->body, $this->headers);
    }

    /** @return array<int, mixed> */
    private function networkOptions(): array
    {
        return [
            CURLOPT_RESOLVE => $this->address->resolution,
            // The settings of the system would send the call through another machine.
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT => self::SECONDS_TO_CONNECT,
            CURLOPT_TIMEOUT_MS => $this->millisecondsLeft(),
            CURLOPT_HEADERFUNCTION => $this->readHeader(...),
            CURLOPT_WRITEFUNCTION => fn(CurlHandle $curl, string $part): int => $this->readBody($part),
        ];
    }

    private function millisecondsLeft(): int
    {
        $left = intdiv($this->end - hrtime(true), 1_000_000);

        return $left > 0
            ? $left
            : throw new ServiceUnavailable("No time is left to call {$this->address->hostAndPort}.");
    }

    /** @return array<int, mixed> */
    private static function requestOptions(HttpRequest $request, string $traceparent): array
    {
        $trace = $traceparent === '' ? [] : ["traceparent: {$traceparent}"];
        // Without these two names, curl invents a type for an empty body, and waits before it sends a large one.
        $hasNoType = $request->files === [] && $request->header('Content-Type') === '';
        $silenced = ['Expect:', ...($hasNoType ? ['Content-Type:'] : [])];
        $body = $request->bodyForCurl();
        $hasBody = $body !== '' || in_array($request->method, ['POST', 'PUT', 'PATCH'], true);

        return [
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_NOBODY => $request->method === 'HEAD',
            CURLOPT_HTTPHEADER => [...$silenced, ...$request->headerLines(), ...$trace],
        ] + ($hasBody ? [CURLOPT_POSTFIELDS => $body] : []);
    }

    /** @return int less than what came, to stop before the body of a subscriber, which nobody reads */
    private function readHeader(CurlHandle $curl, string $line): int
    {
        if ($this->options->isToSubscriber && trim($line) === '' && self::status($curl) >= self::FIRST_FINAL_STATUS) {
            $this->isAnswered = true;

            return 0;
        }

        if (str_starts_with($line, 'HTTP/')) {
            // An answer such as 103 comes before the real one.
            $this->headers = [];
        }

        $name = strtolower((string) strstr($line, ':', before_needle: true));

        if ($name !== '') {
            $before = isset($this->headers[$name]) ? "{$this->headers[$name]}, " : '';
            $this->headers[$name] = $before . trim(substr($line, strlen($name) + 1));
        }

        return strlen($line);
    }

    /** @return int less than what came, to stop an answer that is too long */
    private function readBody(string $part): int
    {
        $this->body .= $part;

        return $this->isTooLong() ? 0 : strlen($part);
    }

    private function failure(CurlHandle $curl): ServiceFailed|ServiceUnavailable
    {
        $name = $this->address->hostAndPort;

        if ($this->isTooLong()) {
            $withoutItsBody = new HttpResponse(self::status($curl), headers: $this->headers);

            return new ServiceFailed(
                "{$name} answered more than {$this->options->megabytes} MB.",
                $withoutItsBody,
                isTooLarge: true,
            );
        }

        $says = "The call to {$name} failed: " . curl_error($curl);

        // Without this time, not one byte of the request left.
        return curl_getinfo($curl, CURLINFO_PRETRANSFER_TIME_T) === 0
            ? new ServiceUnavailable($says)
            : new ServiceFailed($says);
    }

    private function isTooLong(): bool
    {
        return strlen($this->body) > $this->options->megabytes * self::BYTES_OF_A_MEGABYTE;
    }

    private static function status(CurlHandle $curl): int
    {
        return curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    }
}
