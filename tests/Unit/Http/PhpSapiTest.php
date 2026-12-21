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
        $sapi->header('HTTP/1.1 201 Created', true, 201);

        self::assertSame(201, http_response_code());
    }
}
