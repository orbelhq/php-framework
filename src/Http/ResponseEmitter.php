<?php

declare(strict_types=1);

namespace Orbel\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * Sends a PSR-7 response to the SAPI (FrankenPHP, PHP-FPM or the built-in server).
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ResponseEmitter
{
    public function emit(ResponseInterface $response): void
    {
        header_remove('X-Powered-By'); // the PHP version helps an attacker only
        $status = $response->getStatusCode();
        $statusLine = sprintf('HTTP/%s %d %s', $response->getProtocolVersion(), $status, $response->getReasonPhrase());
        header($statusLine, true, $status);

        foreach ($response->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                header($name . ': ' . $value, false);
            }
        }

        $body = $response->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
        }

        while (!$body->eof()) {
            echo $body->read(8192);
        }
    }
}
