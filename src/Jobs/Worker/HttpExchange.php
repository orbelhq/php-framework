<?php

declare(strict_types=1);

namespace Orbel\Jobs\Worker;

use Closure;
use Orbel\Http\Message\OutgoingResponse;

/**
 * One request to the internal port of the worker, and its answer.
 *
 * @internal
 */
final readonly class HttpExchange
{
    private const int MOST_BYTES_OF_A_LINE = 8_192;

    private const int MOST_LINES = 100;

    private const int SECONDS_TO_ASK = 2;

    private const int SECONDS_TO_ANSWER = 20;

    /** @param resource $connection */
    private function __construct(private mixed $connection) {}

    /** @param resource $connection */
    public static function on(mixed $connection): self
    {
        return new self($connection);
    }

    /**
     * The system ends the process when the request, then the answer, takes too long.
     *
     * @param Closure(string): OutgoingResponse $answer receives the path
     */
    public function run(Closure $answer): void
    {
        pcntl_signal(SIGALRM, SIG_DFL);
        pcntl_alarm(self::SECONDS_TO_ASK);
        $path = $this->readPath();
        pcntl_alarm(self::SECONDS_TO_ANSWER);

        if ($path !== '') {
            $this->write($answer($path));
        }
    }

    /** All the request is read: otherwise the end of the connection could erase the answer. */
    private function readPath(): string
    {
        $path = explode(' ', $this->readLine())[1] ?? '';

        for ($line = 1; $line < self::MOST_LINES && trim($this->readLine()) !== ''; ++$line);

        return (string) strtok($path, '?');
    }

    private function readLine(): string
    {
        return (string) fgets($this->connection, self::MOST_BYTES_OF_A_LINE);
    }

    private function write(OutgoingResponse $response): void
    {
        $lines = ["HTTP/1.1 {$response->status} "];
        $headers = [
            ...$response->headers,
            ...$response->status === 204 ? [] : ['Content-Length' => (string) strlen($response->content)],
            'Connection' => 'close',
        ];

        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }

        fwrite($this->connection, implode("\r\n", $lines) . "\r\n\r\n{$response->content}");
        fclose($this->connection);
    }
}
