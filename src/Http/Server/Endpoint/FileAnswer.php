<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use LogicException;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\FileId;
use Orbel\Files\FileName;
use Orbel\Files\StoredFile;
use Orbel\Files\StoredFileReader;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Override;

/**
 * Sends a file as a download (B9). Everybody can keep a public one for a moment, and see it when it is an image (B42).
 *
 * @internal
 */
final readonly class FileAnswer implements ActionAnswer
{
    /** SVG is not there: it can hold code. */
    private const array SAFE_IMAGES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    public function __construct(private StoredFileReader $files, private bool $isPublic) {}

    #[Override]
    public function to(Request $request, View|Page|FileId|null $shown): OutgoingResponse
    {
        $id = $shown instanceof FileId ? $shown : throw new LogicException('The FileId is not checked (B9).');

        // The content of an identifier never changes.
        $kept = $this->isPublic ? ['Cache-Control' => 'public, max-age=300', 'ETag' => "\"{$id->value}\""] : [];

        return $this->isPublic && self::hasAlready($id, $request->header('If-None-Match'))
            ? new OutgoingResponse(304, headers: $kept)
            : $this->content($this->files->read($id))->withHeadersOfTheCore($kept);
    }

    /** As RFC 9110, section 13.1.2, compares them. */
    private static function hasAlready(FileId $id, string $known): bool
    {
        preg_match_all('/"([^"]*)"/', $known, $tags);

        return trim($known) === '*' || in_array($id->value, $tags[1], true);
    }

    private function content(StoredFile $file): OutgoingResponse
    {
        $isShown = $this->isPublic && in_array($file->type, self::SAFE_IMAGES, true);

        return new OutgoingResponse(200, pieces: $file->pieces(), headers: [
            'Content-Type' => $file->type,
            'Content-Length' => (string) $file->size,
            'Content-Disposition' => ($isShown ? 'inline' : 'attachment') . '; ' . FileName::inHeader($file->name),
        ]);
    }
}
