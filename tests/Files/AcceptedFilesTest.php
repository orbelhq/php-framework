<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use LogicException;
use Orbel\Files\AcceptedFiles;
use Orbel\Files\File;
use Orbel\Files\UploadedFile;
use Paperwork\Documents\Application\AddReportInput;
use Paperwork\Documents\Application\ReplaceFileInput;
use PHPUnit\Framework\TestCase;

final class AcceptedFilesTest extends TestCase
{
    public function testGivesTheFieldsThatReceiveAFile(): void
    {
        self::assertEquals(
            ['file' => new File(['application/pdf', 'image/png'], maxMegabytes: 1)],
            AcceptedFiles::of(ReplaceFileInput::class),
        );
        self::assertSame([], AcceptedFiles::of(AddReportInput::class));
    }

    public function testReadsTheParametersOfAConstructor(): void
    {
        $input = new readonly class {
            public function __construct(#[File(types: ['image/png'])] public ?UploadedFile $photo = null) {}
        };

        self::assertSame(['photo'], array_keys(AcceptedFiles::of($input::class)));
    }

    public function testRefusesAFileThatSaysNoType(): void
    {
        $input = new class {
            public ?UploadedFile $photo = null;
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('$photo: an UploadedFile and #[File] go together');

        AcceptedFiles::of($input::class);
    }

    public function testRefusesTheTypesOfAnotherField(): void
    {
        $input = new class {
            #[File(types: ['image/png'])]
            public string $photo = '';
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('$photo: an UploadedFile and #[File] go together');

        AcceptedFiles::of($input::class);
    }
}
