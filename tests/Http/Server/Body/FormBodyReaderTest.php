<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Body;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Tests\Files\DocumentSite;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FormBodyReaderTest extends TestCase
{
    #[TestWith(['application/json'], 'JSON')]
    #[TestWith(['multipart/mixed; boundary=b'], 'another multipart')]
    #[TestWith([''], 'no type')]
    public function testRefusesAnotherTypeThanAForm(string $type): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));

        $refused = $site->call('POST /v1/documents', '{}', ['content-type' => $type]);

        self::assertSame([415, 'unsupported_media_type'], self::refusal($refused));
        self::assertSame([], $site->contents());
    }

    #[TestWith([''], 'an empty one')]
    #[TestWith(["--b\r\nContent-Disposition: form-data; name=\"file\"; filename=\"a.pdf\"\r\n\r\n%PDF"], 'a cut one')]
    public function testRefusesAnUnreadableForm(string $form): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));

        $refused = $site->call('POST /v1/documents', $form, ['content-type' => 'multipart/form-data; boundary=b']);

        self::assertSame([400, 'invalid_form'], self::refusal($refused));
    }

    public function testRefusesALargeBodyBeforeReadingIt(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));

        $refused = $site->upload('POST /v1/documents', '--b--', ['content-length' => '99999999']);

        self::assertSame([413, 'too_large'], self::refusal($refused));
    }

    public function testRefusesAFileThatIsNotWhatItSays(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));

        $refused = $site->upload('POST /v1/documents', DocumentSite::form('<html></html>'));

        self::assertSame([415, 'unsupported_media_type'], self::refusal($refused));
        self::assertSame([], $site->contents());
    }

    public function testRefusesAFormWithoutItsFile(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));

        self::assertSame([422, 'invalid_input'], self::refusal($site->upload('POST /v1/documents', '--b--')));
    }

    /** @return array{int, string} */
    private static function refusal(OutgoingResponse $response): array
    {
        return [$response->status, $response->errorCode];
    }
}
