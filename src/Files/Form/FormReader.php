<?php

declare(strict_types=1);

namespace Orbel\Files\Form;

use Closure;
use Orbel\Files\File;
use Orbel\Files\ReceivedFile;
use Orbel\Files\TemporaryFile;
use Orbel\Files\UploadedFile;
use Orbel\Http\Message\Problem;
use Orbel\Validation\Fault;

/**
 * Reads the fields of a form, and refuses a file as soon as its field does not accept it (B7).
 *
 * @internal
 */
final class FormReader
{
    /** @var array<string, true> the fields that were there */
    private array $names = [];

    /** @var array<string, string> by field */
    private array $texts = [];

    /** @var array<string, ReceivedFile> by field */
    private array $files = [];

    /**
     * @param array<string, File> $accepted by field
     * @param int $bytesLeft for all the texts
     */
    private function __construct(
        private readonly Multipart $form,
        private readonly array $accepted,
        private int $bytesLeft,
    ) {}

    /**
     * @param array<string, File> $accepted by field
     * @throws UnreadableForm
     */
    public static function read(Multipart $form, array $accepted, int $maxBytesOfTexts): ReceivedForm
    {
        $reader = new self($form, $accepted, $maxBytesOfTexts);

        foreach ($form->parts() as $part) {
            $reader->readPart($part);
        }

        return new ReceivedForm($reader->texts, $reader->files);
    }

    private function readPart(FormPart $part): void
    {
        if (isset($this->names[$part->name])) {
            throw new UnreadableForm('A field is there twice.');
        }

        $this->names[$part->name] = true;

        if ($part->fileName === null) {
            $this->readText($part->name);
        } elseif ($part->fileName === '') {
            // A browser sends this for a field that a person left empty.
            $this->form->read(self::refuseAbove(0, static function (): void {}));
        } else {
            $this->readFile($part, $part->fileName);
        }
    }

    private function readText(string $name): void
    {
        // Many empty fields take memory too.
        $this->bytesLeft -= strlen($name);
        $text = '';
        $this->form->read(self::refuseAbove($this->bytesLeft, static function (string $piece) use (&$text): void {
            $text .= $piece;
        }));
        $this->bytesLeft -= strlen($text);
        $this->texts[$name] = $text;
    }

    private function readFile(FormPart $part, string $fileName): void
    {
        $accepted = $this->accepted[$part->name] ?? throw Problem::invalid([
            new Fault($part->name, Fault::UNKNOWN_FIELD, 'does not receive a file'),
        ]);

        $content = TemporaryFile::open();
        $this->form->read(self::refuseAbove($accepted->maxBytes, $content->write(...)));

        if (!$accepted->accepts($part->type, $content->type())) {
            $detail = "{$part->name} is a file of one of these types: " . implode(', ', $accepted->types) . '.';

            throw new Problem(415, 'unsupported_media_type', $detail);
        }

        $file = UploadedFile::of($fileName, $part->type, $content->size());
        $this->files[$part->name] = new ReceivedFile($file, $content);
    }

    /**
     * @param Closure(string): void $take
     * @return Closure(string): void
     */
    private static function refuseAbove(int $maxBytes, Closure $take): Closure
    {
        $received = 0;

        return static function (string $piece) use ($maxBytes, $take, &$received): void {
            $received += strlen($piece);

            if ($received > $maxBytes) {
                throw Problem::tooLarge();
            }

            $take($piece);
        };
    }
}
