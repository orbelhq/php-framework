<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Orbel\Http\PhpSapi;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Under the CLI, PHP keeps the status code of a status line but lists no header.
 */
final class PhpSapiTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testAStatusLineSetsTheStatusCode(): void
    {
        $sapi = new PhpSapi();
        $sapi->removeHeader('X-Powered-By');
        $sapi->status('HTTP/1.1 201 Created', 201);

        self::assertSame(201, http_response_code());
    }

    /**
     * PHP answers 302 to a Location line after a 200: the line reached PHP.
     */
    #[RunInSeparateProcess]
    public function testAHeaderLineReachesPhp(): void
    {
        $sapi = new PhpSapi();
        $sapi->status('HTTP/1.1 200 OK', 200);
        $sapi->header('Location: /notes/1');

        self::assertSame(302, http_response_code());
    }
}
