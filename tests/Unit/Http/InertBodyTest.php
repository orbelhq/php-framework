<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Nyholm\Psr7\Response;
use Orbel\Http\InertBody;
use Orbel\Http\UnsafeBodyException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class InertBodyTest extends TestCase
{
    public function testAnEmptyBodyNeedsNoHeader(): void
    {
        self::assertSame('', new InertBody(new Response(204))->read(8192));
    }

    public function testJsonServedWithNosniffIsSentUnchanged(): void
    {
        $headers = ['Content-Type' => 'application/json', 'X-Content-Type-Options' => 'NoSniff'];

        self::assertSame('{"a":"<b>"}', new InertBody(new Response(200, $headers, '{"a":"<b>"}'))->read(8192));
    }

    public function testABodyWithoutNosniffIsRefused(): void
    {
        $this->expectExceptionObject(
            new UnsafeBodyException('A response with a body must be sent with X-Content-Type-Options: nosniff.'),
        );
        new InertBody(new Response(200, ['Content-Type' => 'application/json'], '{}'));
    }

    #[TestWith(['text/html; charset=utf-8', "default-src 'none'; frame-ancestors 'none'"])]
    #[TestWith(['text/html', "script-src 'none'; script-src *"])]
    #[TestWith(['text/html', "default-src 'NONE'"])]
    #[TestWith(['text/html', 'default-src'])]
    #[TestWith(['text/html', "img-src 'self', default-src 'none'"])]
    #[TestWith(['text/html', "script-src 'sha384-oqVuAfXRKap7fdgcCY5uykM6+R9GqQ8K/uxy9rx7HNQlGYl1kPzQho1wx4JwY8w=='"])]
    #[TestWith(['text/html', "script-src 'nonce-a_b-C/9+'"])]
    #[TestWith(['text/html', "default-src 'none'; script-src 'nonce-abc' 'self'"])]
    #[TestWith(['image/svg+xml', "script-src 'sha256-abc='; default-src *"])]
    public function testADocumentRunningOnlyItsOwnScriptsIsSent(string $type, string $policy): void
    {
        self::assertSame('<p>', new InertBody(self::document($type, $policy))->read(8192));
    }

    #[TestWith(['text/html', ''])]
    #[TestWith(['application/xhtml+xml', "default-src 'self' https://cdn.example.com"])]
    #[TestWith(['text/xml', "script-src 'unsafe-inline'"])]
    #[TestWith(['application/xml', "default-src 'none'; script-src *"])]
    #[TestWith(['image/svg+xml', "img-src 'none'"])]
    #[TestWith(['Text/HTML', 'script-src *'])]
    #[TestWith(['text/html ; charset=utf-8', 'script-src *'])]
    #[TestWith(['text/xsl', "img-src 'none'"])]
    #[TestWith(['text/plain, text/html', "img-src 'none'"])]
    #[TestWith(['text/plain; charset=utf-8, text/html', "img-src 'none'"])]
    #[TestWith(['text/html', "img-src 'self', script-src-elem *; script-src 'none'"])]
    #[TestWith(['text/html', "default-src 'none'; Script-Src *"])]
    #[TestWith(['text/html', "script-src 'none'; script-src-elem *"])]
    #[TestWith(['text/html', "default-src 'none'; script-src-attr 'unsafe-inline'"])]
    #[TestWith(['text/html', "default-src x'none'"])]
    #[TestWith(['text/html', "default-src 'self'x"])]
    #[TestWith(['text/html x', "img-src 'none'"])]
    #[TestWith(["text/html\tx", "img-src 'none'"])]
    #[TestWith(['text/html(c)', "img-src 'none'"])]
    #[TestWith(['text/rdf', "img-src 'none'"])]
    #[TestWith(['multipart/x-mixed-replace; boundary=x', "img-src 'none'"])]
    #[TestWith(['application/xhtml+xml', "img-src 'none'"])]
    #[TestWith(['text/html', "script-src 'nonce-\xC3\xA9'"])]
    #[TestWith(['text/html', "script-src 'nonce-a b'"])]
    public function testADocumentThatCouldRunAnotherScriptIsRefused(string $type, string $policy): void
    {
        $this->expectExceptionObject(new UnsafeBodyException(
            'An HTML or XML response must be sent with a Content-Security-Policy that runs only its own scripts.',
        ));
        new InertBody(self::document($type, $policy));
    }

    private static function document(string $type, string $policy): Response
    {
        return new Response(
            200,
            ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => $policy],
            '<p>',
        );
    }
}
