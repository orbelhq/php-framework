<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Form;

use ArrayIterator;
use Orbel\Files\Form\Multipart;
use Orbel\Files\Form\UnreadableForm;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MultipartTest extends TestCase
{
    private const string TYPE = 'multipart/form-data; boundary=end-of-part';

    private const string FORM = "--end-of-part\r\nContent-Disposition: form-data; name=\"note\"\r\n\r\nOne\r\ntwo"
        . "\r\n--end-of-part\r\nContent-Disposition: form-data; name=\"file\"; filename=\"a; b.pdf\"\r\n"
        . "Content-Type: application/pdf\r\n\r\n%PDF--end-of-par\r\n--end-of-part--\r\n";

    #[TestWith([1], 'one byte at a time')]
    #[TestWith([7], 'seven bytes at a time')]
    #[TestWith([10_000], 'all at once')]
    public function testReadsEachPartWhateverThePieces(int $bytes): void
    {
        $form = new Multipart(new ArrayIterator(str_split(self::FORM, max(1, $bytes))), self::TYPE);

        self::assertSame([
            ['note', null, '', "One\r\ntwo"],
            ['file', 'a; b.pdf', 'application/pdf', '%PDF--end-of-par'],
        ], self::parts($form));
    }

    public function testReadsAnEmptyPart(): void
    {
        $part = "--b\r\nContent-Disposition: form-data; name=\"note\"\r\n\r\n\r\n--b--";
        $form = new Multipart(new ArrayIterator([$part]), 'multipart/form-data; boundary="b"');

        self::assertSame([['note', null, '', '']], self::parts($form));
    }

    #[TestWith(['--end-of-part--'], 'a form without a part')]
    #[TestWith(["hello\r\n--end-of-part--\r\ngoodbye"], 'a text around the form')]
    public function testReadsNoPart(string $body): void
    {
        self::assertSame([], self::parts(new Multipart(new ArrayIterator([$body]), self::TYPE)));
    }

    #[TestWith([''], 'nothing')]
    #[TestWith(['--end-of-part'], 'a boundary alone')]
    #[TestWith(['--end-of-party--'], 'another boundary')]
    #[TestWith(["--end-of-part\r\n\r\ntext\r\n--end-of-part--"], 'a part without a header')]
    #[TestWith(["--end-of-part\r\nContent-Disposition: form-data; name=\"note\"\r\n\r\nte"], 'a part that stops')]
    public function testRefusesABodyThatIsNotAForm(string $body): void
    {
        $this->expectException(UnreadableForm::class);

        self::parts(new Multipart(new ArrayIterator([$body]), self::TYPE));
    }

    public function testRefusesHeadersThatAreTooLong(): void
    {
        $this->expectException(UnreadableForm::class);
        $this->expectExceptionMessage('too long');

        $body = "--end-of-part\r\nX-Long: " . str_repeat('a', 9_000);
        self::parts(new Multipart(new ArrayIterator([$body]), self::TYPE));
    }

    #[TestWith(['multipart/form-data'], 'no boundary')]
    #[TestWith(['multipart/form-data; boundary='], 'an empty boundary')]
    #[TestWith(['multipart/form-data; boundary="a '], 'a quote that is not closed')]
    public function testRefusesATypeWithoutABoundary(string $type): void
    {
        $this->expectException(UnreadableForm::class);

        new Multipart(new ArrayIterator([self::FORM]), $type);
    }

    /** @return list<array{string, ?string, string, string}> */
    private static function parts(Multipart $form): array
    {
        $parts = [];

        foreach ($form->parts() as $part) {
            $content = '';
            $form->read(static function (string $piece) use (&$content): void {
                $content .= $piece;
            });
            $parts[] = [$part->name, $part->fileName, $part->type, $content];
        }

        return $parts;
    }
}
