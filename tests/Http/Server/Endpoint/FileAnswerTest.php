<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Endpoint;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Tests\Files\DocumentSite;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FileAnswerTest extends TestCase
{
    private const string GIF = "GIF89a\x01\x00\x01\x00\x00\x00\x00";

    private const string PNG = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR"
        . "\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00";

    private const string SVG = '<svg xmlns="http://www.w3.org/2000/svg"></svg>';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSendsAFileAsADownload(string $server): void
    {
        $site = new DocumentSite(TestDatabase::empty($server));
        $document = $site->createDocument();

        $sent = $site->call("GET {$document}/file", '');

        self::assertSame([200, DocumentSite::PDF], [$sent->status, self::contentOf($sent)]);
        $headers = array_filter(
            $sent->headers,
            static fn(string $name): bool => !str_starts_with($name, 'RateLimit'),
            ARRAY_FILTER_USE_KEY,
        );
        self::assertEquals([
            'Content-Type' => 'application/pdf',
            'Content-Length' => '8',
            'Content-Disposition' => "attachment; filename=\"bill.pdf\"; filename*=UTF-8''bill.pdf",
        ], $headers);
    }

    public function testSendsItsFileToWhoOnlyAcceptsImages(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));
        $address = self::publish($site, self::GIF, 'image/gif');

        self::assertSame(200, $site->call("GET {$address}", '', ['accept' => 'image/*'])->status);
    }

    public function testRefusesAFileThatIsRemoved(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));
        $document = $site->createDocument();
        $site->call("POST {$document}/remove-file", '');

        $refused = $site->call("GET {$document}/file", '');

        self::assertSame([404, 'file_not_found'], [$refused->status, $refused->errorCode]);
    }

    public function testNeverShowsAPrivateImage(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));
        $created = $site->upload('POST /v1/pictures', DocumentSite::form(self::GIF, type: 'image/gif'));
        $address = str_replace('/v1/pictures', '/v1/documents', self::addressOf($created));

        $sent = $site->call("GET {$address}", '', ['if-none-match' => '*']);

        self::assertSame(200, $sent->status);
        self::assertStringStartsWith('attachment; ', $sent->headers['Content-Disposition'] ?? '');
    }

    #[TestWith([self::GIF, 'image/gif', 'inline'], 'a GIF image')]
    #[TestWith(["\xff\xd8\xff\xe0\x00\x10JFIF\x00", 'image/jpeg', 'inline'], 'a JPEG image')]
    #[TestWith([self::PNG, 'image/png', 'inline'], 'a PNG image')]
    #[TestWith(["RIFF\x04\x00\x00\x00WEBPVP8 ", 'image/webp', 'inline'], 'a WebP image')]
    #[TestWith([self::SVG, 'image/svg+xml', 'attachment'], 'an image that can hold code')]
    #[TestWith([DocumentSite::PDF, 'application/pdf', 'attachment'], 'a document')]
    public function testShowsAPublicFileOnlyWhenItIsASafeImage(string $content, string $type, string $place): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));

        $sent = $site->call('GET ' . self::publish($site, $content, $type), '');

        self::assertSame($content, self::contentOf($sent));
        self::assertStringStartsWith("{$place}; ", $sent->headers['Content-Disposition'] ?? '');
        self::assertSame('public, max-age=300', $sent->headers['Cache-Control'] ?? '');
    }

    #[TestWith(['%s', 304], 'the same')]
    #[TestWith(['W/%s', 304], 'a weak one')]
    #[TestWith(['"another", %s', 304], 'one of several')]
    #[TestWith(['*', 304], 'any')]
    #[TestWith(['"another"', 200], 'another one')]
    public function testSendsAPublicFileOnlyToWhoDoesNotHaveIt(string $known, int $status): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));
        $address = 'GET ' . self::publish($site, self::GIF, 'image/gif');
        $tag = $site->call($address, '')->headers['ETag'] ?? '';

        $again = $site->call($address, '', ['if-none-match' => sprintf($known, $tag)]);

        self::assertSame([$status, $tag], [$again->status, $again->headers['ETag'] ?? '']);
    }

    private static function publish(DocumentSite $site, string $content, string $type): string
    {
        $published = $site->upload('POST /v1/pictures', DocumentSite::form($content, type: $type));

        return self::addressOf($published);
    }

    private static function addressOf(OutgoingResponse $created): string
    {
        return ($created->headers['Location'] ?? $created->content) . '/file';
    }

    private static function contentOf(OutgoingResponse $response): string
    {
        return implode('', iterator_to_array($response->pieces ?? [$response->content], preserve_keys: false));
    }
}
