<?php

declare(strict_types=1);

namespace Orbel\Http;

use LogicException;
use Orbel\Filesystem\Blocks;
use Psr\Http\Message\ResponseInterface;

/**
 * Sends a PSR-7 response to the SAPI (FrankenPHP, PHP-FPM or the built-in server).
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ResponseEmitter
{
    public function __construct(private Sapi $sapi = new PhpSapi()) {}

    /**
     * Sends each header, the status line and the body; nothing is sent when a line could start another header or a
     * browser could run the body, and nothing that the response does not hold, such as a `Content-Type` of PHP.
     *
     * @throws LogicException when a header line holds a line break or a NUL byte
     * @throws UnsafeBodyException when a browser could run the body
     */
    public function emit(ResponseInterface $response): void
    {
        $body = new InertBody($response);
        $this->sendHeaders($response);
        $body->rewind();

        while (!$body->eof()) {
            echo $body->read(Blocks::SIZE);
        }
    }

    /**
     * Sends the response unless the SAPI started another one ({@see Sapi::started()}): the answer of an error that
     * stopped PHP.
     *
     * @throws LogicException when a header line holds a line break or a NUL byte
     * @throws UnsafeBodyException when a browser could run the body
     */
    public function emitFirst(ResponseInterface $response): void
    {
        if (!$this->sapi->started()) {
            $this->emit($response);
        }
    }

    /**
     * Sends each header, then the status line, which PHP would change after a `WWW-Authenticate` or a `Location`
     * line, once every line is checked.
     *
     * @throws LogicException when a header line holds a line break or a NUL byte
     */
    private function sendHeaders(ResponseInterface $response): void
    {
        $status = $response->getStatusCode();
        $version = $response->getProtocolVersion();
        $statusLine = self::line(sprintf('HTTP/%s %d %s', $version, $status, $response->getReasonPhrase()));
        $headers = self::headerLines($response);
        $this->sapi->removeHeader('X-Powered-By'); // the PHP version helps an attacker only
        $this->sapi->noDefaultType();
        $this->sendLines($headers);
        $this->sapi->status($statusLine, $status);
    }

    /**
     * @param list<string> $headers the checked lines
     */
    private function sendLines(array $headers): void
    {
        foreach ($headers as $header) {
            $this->sapi->header($header);
        }
    }

    /**
     * A checked line for each value of each header.
     *
     * @return list<string>
     *
     * @throws LogicException when a line holds a line break or a NUL byte
     */
    private static function headerLines(ResponseInterface $response): array
    {
        $lines = [];

        foreach ($response->getHeaders() as $name => $values) {
            $line = static fn(string $value): string => self::line($name . ': ' . $value);
            array_push($lines, ...array_map($line, $values));
        }

        return $lines;
    }

    /**
     * The header line, checked: a line break or a NUL byte would end it and start a header of its own.
     *
     * @psalm-taint-escape header
     *
     * @throws LogicException when it holds one
     */
    private static function line(string $line): string
    {
        if (strpbrk($line, "\r\n\0") !== false) {
            $shown = addcslashes($line, "\0..\37");

            throw new LogicException(sprintf('The header line "%s" holds a line break or a NUL byte.', $shown));
        }

        return $line;
    }
}
