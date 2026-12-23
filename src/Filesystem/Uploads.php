<?php

declare(strict_types=1);

namespace Orbel\Filesystem;

use InvalidArgumentException;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The files that the clients sent, in the folder `UPLOAD_PATH`. A service names it by its type.
 */
final readonly class Uploads
{
    /**
     * The extensions that a file keeps: images, documents, sound, video and archives, never one that a web server could
     * run or a browser show as a page, such as php, html, svg or xml.
     */
    private const string KEPT = '/^(jpe?g|png|gif|webp|avif|heic|bmp|tiff?|ico|pdf|txt|csv|md|json|rtf|docx?|xlsx?'
        . '|pptx?|od[tsp]|mp3|wav|ogg|oga|flac|m4a|aac|mp4|m4v|mov|webm|ogv|avi|mkv|zip|gz|tgz|bz2|xz|7z|rar|tar'
        . '|epub)\z/';

    /** The extension of an image, whatever the client called it. */
    private const array IMAGES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    public function __construct(private string $path) {}

    /**
     * Keeps a file in a folder of the uploads, for this user only, and gives its path from there:
     * `avatars/9f2c1ab3e4d5f6079f2c1ab3e4d5f607.png`. Its name is random. Its extension comes from its content, or from
     * the name that the client gave when it is the one of a document, a media or an archive.
     *
     * @throws InvalidArgumentException when the folder is not a plain name
     */
    public function store(UploadedFileInterface $file, string $folder): string
    {
        if (preg_match('/^[a-z][a-z0-9_]*\z/', $folder) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is no name of a folder: write it user_photos.', $folder));
        }

        $name = sprintf('%s/%s%s', $folder, bin2hex(random_bytes(16)), self::extension($file));
        $target = $this->path . '/' . $name;
        Folders::create(dirname($target), Folders::PRIVATE_FOLDER);
        $file->moveTo($target);
        Files::mode($target, Files::PRIVATE_FILE);

        return $name;
    }

    private static function extension(UploadedFileInterface $file): string
    {
        $given = strtolower(pathinfo((string) $file->getClientFilename(), PATHINFO_EXTENSION));
        $extension = self::IMAGES[MimeType::of($file)] ?? (preg_match(self::KEPT, $given) === 1 ? $given : '');

        return $extension === '' ? '' : '.' . $extension;
    }
}
