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
     * A status line sent after the line that PHP answers with its own status keeps its code.
     */
    #[RunInSeparateProcess]
    public function testTheStatusLineSentLastKeepsItsCode(): void
    {
        $sapi = new PhpSapi();
        $sapi->header('WWW-Authenticate: Bearer error="insufficient_scope"');
        $sapi->header('Location: /notes/1');
        $sapi->status('HTTP/1.1 403 Forbidden', 403);

        self::assertSame(403, http_response_code());
    }

    #[RunInSeparateProcess]
    public function testNothingHasLeftBeforeTheFirstOutput(): void
    {
        self::assertFalse(new PhpSapi()->started());
    }

    #[RunInSeparateProcess]
    public function testABodyThatWaitsInABufferStartedAResponse(): void
    {
        $this->expectOutputString('partial');
        echo 'partial';

        self::assertTrue(new PhpSapi()->started());
    }

    #[RunInSeparateProcess]
    public function testPhpAddsNoTypeOfItsOwn(): void
    {
        new PhpSapi()->noDefaultType();

        self::assertSame('', ini_get('default_mimetype'));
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
