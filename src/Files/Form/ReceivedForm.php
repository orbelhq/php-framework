<?php

declare(strict_types=1);

namespace Orbel\Files\Form;

use Generator;
use Orbel\Files\ReceivedFile;
use Orbel\Files\UploadedFile;

/** @internal */
final readonly class ReceivedForm
{
    /**
     * @param array<string, string> $texts by field
     * @param array<string, ReceivedFile> $files by field
     */
    public function __construct(public array $texts, public array $files) {}

    /** @return array<string, string|UploadedFile> by field */
    public function fields(): array
    {
        $files = array_map(static fn(ReceivedFile $received): UploadedFile => $received->file, $this->files);

        // The names can be numbers, that `...` would change.
        return $this->texts + $files;
    }

    /**
     * What the form says, without its boundary: a caller draws another one each time that it sends it again.
     *
     * @return Generator<string>
     */
    public function pieces(): Generator
    {
        yield serialize($this->texts);

        foreach ($this->files as $field => $received) {
            yield serialize([$field, $received->file->name, $received->file->type, $received->file->size]);
            yield from $received->content->pieces();
        }
    }
}
