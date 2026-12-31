<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Form;

use ArrayIterator;
use Orbel\Files\File;
use Orbel\Files\Form\FormReader;
use Orbel\Files\Form\Multipart;
use Orbel\Files\Form\ReceivedForm;
use Orbel\Files\Form\UnreadableForm;
use Orbel\Files\UploadedFile;
use Orbel\Http\Message\Problem;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FormReaderTest extends TestCase
{
    private const string PDF = '%PDF-1.7';

    private const string FILE = 'name="proof"; filename="folder/bill.pdf"';

    public function testGivesTheTextsAndTheFiles(): void
    {
        $form = self::read(self::part('name="note"', 'Paid'), self::part(self::FILE, self::PDF, 'application/pdf'));

        $file = $form->fields()['proof'] ?? null;
        self::assertInstanceOf(UploadedFile::class, $file);
        self::assertSame(['bill.pdf', 'application/pdf', 8], [$file->name, $file->type, $file->size]);
        self::assertSame('Paid', $form->fields()['note'] ?? null);
        $content = $form->files['proof']->content->stream ?? self::fail('No file.');
        self::assertSame(self::PDF, stream_get_contents($content, offset: 0));
    }

    public function testTakesNothingFromAFieldThatAPersonLeftEmpty(): void
    {
        $empty = self::part('name="proof"; filename=""', '', 'application/octet-stream');

        self::assertSame([], self::read($empty)->fields());
    }

    #[TestWith(['image/png', self::PDF], 'another type')]
    #[TestWith(['application/pdf', 'hello'], 'another content')]
    #[TestWith(['', self::PDF], 'no type')]
    public function testRefusesAFileThatItsFieldDoesNotAccept(string $type, string $content): void
    {
        $this->expectException(Problem::class);
        $this->expectExceptionMessage('proof is a file of one of these types: application/pdf.');

        self::read(self::part(self::FILE, $content, $type));
    }

    #[TestWith([1_048_576, false], '1 megabyte')]
    #[TestWith([1_048_577, true], 'one byte more')]
    public function testRefusesAFileAboveItsSize(int $size, bool $isRefused): void
    {
        if ($isRefused) {
            $this->expectExceptionObject(new Problem(413, 'too_large', 'The body is too large.'));
        }

        $form = self::read(self::part(self::FILE, str_pad(self::PDF, $size, 'a'), 'application/pdf'));
        self::assertSame($size, $form->files['proof']->file->size ?? 0);
    }

    #[TestWith([10, false], '10 bytes')]
    #[TestWith([11, true], '11 bytes')]
    public function testCountsAllTheTextsTogether(int $size, bool $isRefused): void
    {
        if ($isRefused) {
            $this->expectExceptionObject(new Problem(413, 'too_large', 'The body is too large.'));
        }

        $form = self::read(self::part('name="a"', '123'), self::part('name="b"', str_repeat('c', $size - 5)));
        self::assertCount(2, $form->texts);
    }

    public function testRefusesAFileForAFieldThatReceivesNone(): void
    {
        $this->expectException(Problem::class);
        $this->expectExceptionObject(Problem::invalid([]));

        self::read(self::part('name="note"; filename="a.pdf"', self::PDF, 'application/pdf'));
    }

    public function testRefusesAFieldThatIsThereTwice(): void
    {
        $this->expectException(UnreadableForm::class);

        self::read(self::part('name="note"', 'one'), self::part('name="note"', 'two'));
    }

    private static function read(string ...$parts): ReceivedForm
    {
        $form = new ArrayIterator([implode('', $parts) . '--b--']);

        return FormReader::read(
            new Multipart($form, 'multipart/form-data; boundary=b'),
            ['proof' => new File(['application/pdf'], maxMegabytes: 1)],
            maxBytesOfTexts: 10,
        );
    }

    private static function part(string $names, string $content, string $type = ''): string
    {
        $head = "Content-Disposition: form-data; {$names}" . ($type === '' ? '' : "\r\nContent-Type: {$type}");

        return "--b\r\n{$head}\r\n\r\n{$content}\r\n";
    }
}
