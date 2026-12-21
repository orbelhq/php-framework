<?php

declare(strict_types=1);

namespace Orbel\Http;

use LogicException;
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
     * Sends the status line, each header and the body; nothing is sent when a line could start another header or a
     * browser could run the body.
     *
     * @throws LogicException when a header line holds a line break or a NUL byte
     * @throws UnsafeBodyException when a browser could run the body
     */
    public function emit(ResponseInterface $response): void
    {
        $body = new InertBody($response);
        $status = $response->getStatusCode();
        $statusLine = sprintf('HTTP/%s %d %s', $response->getProtocolVersion(), $status, $response->getReasonPhrase());
        $statusLine = self::line($statusLine);
        $headers = [];

        foreach ($response->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                $headers[] = self::line($name . ': ' . $value);
            }
        }

        $this->sapi->removeHeader('X-Powered-By'); // the PHP version helps an attacker only
        $this->sapi->header($statusLine, true, $status);

        foreach ($headers as $header) {
            $this->sapi->header($header, false);
        }

        $body->rewind();

        while (!$body->eof()) {
            echo $body->read(Blocks::SIZE);
        }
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
