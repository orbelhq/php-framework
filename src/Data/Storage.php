<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Database\Database;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Http\MimeType;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Where resources and repositories keep their rows. By default each table is a JSON file in `data/`:
 * `users` is `data/users.json`. With `STORAGE_DRIVER=database`, it is the SQL table `users`.
 */
final class Storage
{
    /**
     * The extensions an upload keeps: images, documents, sound, video and archives, never one that a web server could
     * run or a browser could render as a page, such as php, html, svg or xml.
     */
    private const string KEPT = '/^(jpe?g|png|gif|webp|avif|heic|bmp|tiff?|ico|pdf|txt|csv|md|json|rtf|docx?|xlsx?'
        . '|pptx?|od[tsp]|mp3|wav|ogg|oga|flac|m4a|aac|mp4|m4v|mov|webm|ogv|avi|mkv|zip|gz|tgz|bz2|xz|7z|rar|tar'
        . '|epub)\z/';

    /**
     * The extension of an image, from its content: a JPEG, PNG, GIF or WebP file keeps no other.
     */
    private const array IMAGES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    /** @var (Closure(string): list<string>)|null the unique columns of a table, from its name */
    private ?Closure $unique = null;

    /**
     * @param (Closure(): Database)|null $database the SQL database, null to use JSON files
     */
    public function __construct(private readonly string $path, private readonly ?Closure $database = null) {}

    /**
     * The same storage, whose JSON tables refuse a row that shares a value of these columns with another row, as the
     * UNIQUE constraints of the SQL tables do.
     *
     * @param Closure(string): list<string> $columns the unique columns of a table, from its name
     */
    public function unique(Closure $columns): self
    {
        $storage = clone $this;
        $storage->unique = $columns;

        return $storage;
    }

    /**
     * @throws ModelException when the name is not a plain identifier, such as `../users`
     */
    public function table(string $name): Table
    {
        if (preg_match(Database::IDENTIFIER, $name) !== 1) {
            throw new ModelException(sprintf('"%s" is not a valid table name.', $name));
        }

        if ($this->database !== null) {
            return new SqlTable(($this->database)(), $name);
        }

        return new JsonTable(sprintf('%s/data/%s.json', $this->path, $name), $this->unique);
    }

    /**
     * Stores an uploaded file under `storage/uploads/{folder}` with a random name and returns its path from the
     * storage folder: `uploads/avatars/9f2c1ab3e4d5f607.png`. The client file name is never used: an image takes the
     * extension of its content, any other file keeps its extension only when it is on the list above.
     *
     * @throws ModelException when the folder is not a plain identifier
     */
    public function upload(UploadedFileInterface $file, string $folder): string
    {
        if (preg_match(Database::IDENTIFIER, $folder) !== 1) {
            throw new ModelException(sprintf('"%s" is not a valid folder name.', $folder));
        }

        $relative = sprintf('uploads/%s/%s%s', $folder, bin2hex(random_bytes(8)), self::extension($file));
        $target = $this->path . '/' . $relative;

        Folders::create(dirname($target), Folders::PRIVATE_FOLDER);
        $file->moveTo($target);
        Files::mode($target, Files::PRIVATE_FILE);

        return $relative;
    }

    private static function extension(UploadedFileInterface $file): string
    {
        $type = MimeType::of($file);

        if (isset(self::IMAGES[$type])) {
            return '.' . self::IMAGES[$type];
        }

        $extension = strtolower(pathinfo((string) $file->getClientFilename(), PATHINFO_EXTENSION));

        return preg_match(self::KEPT, $extension) === 1 ? '.' . $extension : '';
    }
}
