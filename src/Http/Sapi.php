<?php

declare(strict_types=1);

namespace Orbel\Http;

/**
 * The headers of the server API that sends the response: FrankenPHP, PHP-FPM or the built-in server.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
interface Sapi
{
    public function removeHeader(string $name): void;

    /**
     * Whether a response started: its status and headers have left, or its body waits to go with them. A response
     * that started cannot be replaced.
     */
    public function started(): bool;

    /**
     * Sends no `Content-Type` of its own: PHP adds `default_mimetype`, `text/html`, to a response without one.
     */
    public function noDefaultType(): void;

    /**
     * Sends the status line, such as `HTTP/1.1 201 Created`, with its code. It comes after the headers: PHP turns
     * the status into `401` for a `WWW-Authenticate` line and into `302` for a `Location` line.
     *
     * @psalm-taint-sink header $line
     */
    public function status(string $line, int $code): void;

    /**
     * Sends a header line, kept beside the lines of the same name sent before it.
     *
     * @psalm-taint-sink header $line
     */
    public function header(string $line): void;
}
