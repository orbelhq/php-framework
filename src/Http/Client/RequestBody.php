<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use CURLStringFile;
use LogicException;
use Orbel\Files\FileContent;
use Orbel\Http\Message\Json;
use SensitiveParameter;

/** @internal */
final readonly class RequestBody
{
    /**
     * @param string $type empty for files, because curl writes it with the text that separates them
     * @param ?array<string, int|string> $form null when this body has no fields
     * @param array<string, FileContent> $files by field
     */
    private function __construct(
        public string $text = '',
        public string $type = '',
        public ?array $form = null,
        public array $files = [],
    ) {}

    public static function text(#[SensitiveParameter] string $text, string $type): self
    {
        return new self($text, $type);
    }

    /** @param array<mixed> $fields */
    public static function json(#[SensitiveParameter] array $fields): self
    {
        return new self(Json::text($fields), 'application/json');
    }

    /** @param array<string, int|string> $fields */
    public static function form(#[SensitiveParameter] array $fields): self
    {
        return new self(http_build_query($fields), 'application/x-www-form-urlencoded', $fields);
    }

    public static function file(string $field, FileContent $file): self
    {
        self::refuseCutName($field);
        self::refuseCutName($file->name);

        if (preg_match('#\A[^\s\0/;]+/[^\s\0/;]+(;[^\r\n\0]*)?\z#', $file->type) !== 1) {
            throw new LogicException('The type of a file looks like application/pdf (B45).');
        }

        return new self(form: [], files: [$field => $file]);
    }

    /** Only a form and files go together: they have the same fields. */
    public function joinedWith(self $other): self
    {
        $isUpload = $this->files !== [] || $other->files !== [];

        if (!$isUpload || $this->form === null || $other->form === null || $this->sharesAFieldWith($other)) {
            throw new LogicException(
                'This call already has a body. Give JSON, a text, or a form with files, and each field once (B45).',
            );
        }

        $form = $this->form + $other->form;
        array_map(self::refuseCutName(...), array_map(strval(...), array_keys($form)));

        return new self(form: $form, files: $this->files + $other->files);
    }

    public function addTypeTo(RequestHeaders $headers): RequestHeaders
    {
        if ($this->files !== [] && $headers->has('Content-Type')) {
            throw new LogicException(
                'A call with files says its Content-Type itself. Remove yours from withHeaders() (B45).',
            );
        }

        return $this->type === '' ? $headers : $headers->withDefault('Content-Type', $this->type);
    }

    /** @return string|array<string, int|string|CURLStringFile> */
    public function forCurl(): string|array
    {
        $files = array_map(
            static fn(FileContent $file): CURLStringFile
                => new CURLStringFile($file->content, $file->name, $file->type),
            $this->files,
        );

        return $files === [] ? $this->text : ($this->form ?? []) + $files;
    }

    private function sharesAFieldWith(self $other): bool
    {
        return array_intersect_key(
            ($this->form ?? []) + $this->files,
            ($other->form ?? []) + $other->files,
        ) !== [];
    }

    /** With a zero byte, curl sends `a.php` for `a.php\0.pdf`. */
    private static function refuseCutName(string $name): void
    {
        if (str_contains($name, "\0")) {
            throw new LogicException('The name of a file or of its field has a zero byte (B45).');
        }
    }
}
