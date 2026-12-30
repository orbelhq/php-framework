<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use LogicException;
use Orbel\Files\FileContent;
use Orbel\Http\Client\HttpRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RequestBodyTest extends TestCase
{
    /** @param Closure(HttpRequest): HttpRequest $with */
    #[DataProvider('uploads')]
    public function testSendsAFormWithItsFiles(Closure $with): void
    {
        $response = $with(Service::request())->post(Service::url());

        self::assertSame(['to' => 'Zoé', 'times' => '2'], $response->json()['form'] ?? null);
        self::assertSame([
            'fields' => ['pdf', 'csv'],
            'types' => ['é.pdf' => 'application/pdf', 'c.csv' => 'text/csv'],
            'contents' => ['%PDF', 'id'],
        ], $response->json()['files'] ?? null);
    }

    /** @return iterable<string, array{Closure(HttpRequest): HttpRequest}> */
    public static function uploads(): iterable
    {
        $form = ['to' => 'Zoé', 'times' => 2];
        $pdf = new FileContent('é.pdf', 'application/pdf', '%PDF');
        $csv = new FileContent('c.csv', 'text/csv; charset=utf-8', 'id');

        yield 'the form first' => [static fn(HttpRequest $request): HttpRequest
            => $request->withForm($form)->withFile('pdf', $pdf)->withFile('csv', $csv)];
        yield 'the form last' => [static fn(HttpRequest $request): HttpRequest
            => $request->withFile('pdf', $pdf)->withFile('csv', $csv)->withForm($form)];
    }

    public function testShowsATestTheFormAndTheFiles(): void
    {
        $file = new FileContent('a.pdf', 'application/pdf', '%PDF');
        $request = Service::request()->withForm(['to' => 'ada'])->withFile('pdf', $file);

        self::assertSame([['to' => 'ada'], ['pdf' => $file]], [$request->form, $request->files]);
    }

    #[TestWith(["application/pdf\r\nX-Shop: 1"], 'two lines')]
    #[TestWith(["application/pdf; a=b\nX-Shop: 1"], 'two lines in a parameter')]
    #[TestWith(["application/pdf; a=b\rX-Shop: 1"], 'the end of a line in a parameter')]
    #[TestWith(["application/pdf; a=b\0"], 'a zero byte in a parameter')]
    #[TestWith(["a\nb/pdf"], 'two lines before the slash')]
    #[TestWith(["application/p\0df"], 'a zero byte')]
    #[TestWith([''], 'nothing')]
    #[TestWith(['pdf'], 'half a type')]
    public function testRefusesAWrongTypeOfFile(string $type): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The type of a file looks like application/pdf (B45).');

        Service::request()->withFile('pdf', new FileContent('a.pdf', $type, '%PDF'));
    }

    #[TestWith(["to\0x", 'pdf', 'a.pdf'], 'a field of the form')]
    #[TestWith(['to', "pdf\0x", 'a.pdf'], 'the field of a file')]
    #[TestWith(['to', 'pdf', "a.php\0.pdf"], 'the name of a file')]
    public function testRefusesANameThatWouldBeCut(string $field, string $fieldOfFile, string $name): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('has a zero byte');

        $file = new FileContent($name, 'application/pdf', '%PDF');
        Service::request()->withForm([$field => 'ada'])->withFile($fieldOfFile, $file);
    }

    public function testRefusesATextThatLooksLikeAForm(): void
    {
        $text = Service::request()->withBody('a=b', 'application/x-www-form-urlencoded');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('already has a body');

        $text->withFile('pdf', new FileContent('a.pdf', 'application/pdf', '%PDF'));
    }

    #[TestWith(['text/csv'], 'another type')]
    #[TestWith([''], 'an empty type')]
    public function testSaysItselfTheTypeOfAnUpload(string $type): void
    {
        $file = new FileContent('a.pdf', 'application/pdf', '%PDF');
        $upload = Service::request()->withHeaders(['Content-Type' => $type])->withFile('pdf', $file);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A call with files says its Content-Type itself.');

        $upload->post(Service::url());
    }

    /** @param Closure(HttpRequest): mixed $call */
    #[DataProvider('impossibleUploads')]
    public function testRefusesAnUploadThatMakesNoSense(Closure $call, string $sentence): void
    {
        $file = new FileContent('a.pdf', 'application/pdf', '%PDF');
        $upload = Service::request()->withForm(['to' => 'ada'])->withFile('pdf', $file);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        $call($upload);
    }

    /** @return iterable<string, array{Closure(HttpRequest): mixed, string}> */
    public static function impossibleUploads(): iterable
    {
        $url = Service::url();
        $file = new FileContent('a.pdf', 'application/pdf', '%PDF');

        yield 'a file and a field of the same name' => [
            static fn(HttpRequest $upload): mixed => $upload->withFile('to', $file),
            'each field once',
        ];
        yield 'files and JSON' => [
            static fn(HttpRequest $upload): mixed => $upload->post($url, []),
            'already has a body',
        ];
        yield 'files and a text' => [
            static fn(HttpRequest $upload): mixed => $upload->withBody('a', 'text/plain'),
            'already has a body',
        ];
        yield 'two files in a field' => [
            static fn(HttpRequest $upload): mixed => $upload->withFile('pdf', $file),
            'each field once',
        ];
    }
}
