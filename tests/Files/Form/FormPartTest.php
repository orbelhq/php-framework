<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Form;

use Orbel\Files\Form\FormPart;
use Orbel\Files\Form\UnreadableForm;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FormPartTest extends TestCase
{
    #[TestWith(['name="note"', 'note', null], 'a text')]
    #[TestWith(['name=note', 'note', null], 'a name without quotes')]
    #[TestWith(['name="file"; filename="a; b.pdf"', 'file', 'a; b.pdf'], 'a file')]
    #[TestWith(['filename="a.pdf"; name="file"', 'file', 'a.pdf'], 'another order')]
    #[TestWith(['name="file"; filename=""', 'file', ''], 'a file without a name')]
    #[TestWith(['name="file"; filename="say \"hello\".pdf"', 'file', 'say "hello".pdf'], 'a quote in the name')]
    #[TestWith(['name="file"; filename="..\\\\a.pdf"', 'file', '..\a.pdf'], 'a path of Windows')]
    #[TestWith(["name=\"file\"; filename=\"a\"; filename*=UTF-8''b", 'file', 'a'], 'a second name')]
    public function testReadsTheNames(string $parameters, string $name, ?string $fileName): void
    {
        $part = FormPart::of("Content-Disposition: form-data; {$parameters}");

        self::assertSame([$name, $fileName], [$part->name, $part->fileName]);
    }

    public function testReadsTheTypeInSmallLetters(): void
    {
        $head = "content-type: Text/CSV; charset=utf-8\r\ncontent-disposition: form-data; name=\"file\"";

        self::assertSame('text/csv', FormPart::of($head)->type);
    }

    #[TestWith(['Content-Type: text/plain'], 'no name at all')]
    #[TestWith(['Content-Disposition: form-data'], 'no parameter')]
    #[TestWith(['Content-Disposition: form-data; filename="a.pdf"'], 'only the name of a file')]
    #[TestWith(["Content-Disposition: form-data; name=\"file\"\r\nContent-Type"], 'a header without a colon')]
    #[TestWith(['Content-Disposition: attachment; name="note"'], 'something else than a form')]
    #[TestWith(['Content-Disposition: form-data; name="note'], 'a quote that is not closed')]
    public function testRefusesAnUnreadablePart(string $head): void
    {
        $this->expectException(UnreadableForm::class);

        FormPart::of($head);
    }
}
