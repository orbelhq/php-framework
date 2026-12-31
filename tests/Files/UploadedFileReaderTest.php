<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;

final class UploadedFileReaderTest extends TestCase
{
    public function testRefusesATextInPlaceOfAFile(): void
    {
        $site = new DocumentSite(TestDatabase::empty('sqlite:'));
        $form = "--b\r\nContent-Disposition: form-data; name=\"file\"\r\n\r\n%PDF-1.7\r\n--b--";

        $refused = $site->upload('POST /v1/documents', $form);

        self::assertSame(422, $refused->status);
        self::assertStringContainsString('"code":"wrong_type"', $refused->content);
    }
}
