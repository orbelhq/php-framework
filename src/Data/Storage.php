<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Database\Database;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Where resources and repositories keep their rows. By default each table is a JSON file in `data/`:
 * `users` is `data/users.json`. With `STORAGE_DRIVER=database`, it is the SQL table `users`.
 */
final readonly class Storage
{
    /**
     * Extensions a web server could run or a browser could execute: an upload never keeps them.
     */
    private const RUNNABLE = '/^(php\d?|phtml|phar|pht|phps|cgi|pl|py|rb|sh|exe|bat|cmd|com|jar|aspx?|jspx?|cfm'
        . '|s?html?|xht(ml?)?|xml|xslt?|svg|js|mjs|swf|htaccess)\z/';

    /**
     * @param (Closure(): Database)|null $database the SQL database, null to use JSON files
     */
    public function __construct(private string $path, private ?Closure $database = null) {}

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

        return new JsonTable(sprintf('%s/data/%s.json', $this->path, $name));
    }

    /**
     * Stores an uploaded file under `storage/uploads/{folder}` with a random name and returns its path from the
     * storage folder: `uploads/avatars/9f2c1ab3e4d5f607.png`. The client file name is never used.
     *
     * @throws ModelException when the folder is not a plain identifier
     */
    public function upload(UploadedFileInterface $file, string $folder): string
    {
        if (preg_match(Database::IDENTIFIER, $folder) !== 1) {
            throw new ModelException(sprintf('"%s" is not a valid folder name.', $folder));
        }

        $extension = strtolower(pathinfo((string) $file->getClientFilename(), PATHINFO_EXTENSION));
        $safe = preg_match('/^[a-z0-9]{1,8}\z/', $extension) === 1 && preg_match(self::RUNNABLE, $extension) !== 1;
        $extension = $safe ? '.' . $extension : '';
        $relative = sprintf('uploads/%s/%s%s', $folder, bin2hex(random_bytes(8)), $extension);

        if (!is_dir(dirname($this->path . '/' . $relative))) {
            mkdir(dirname($this->path . '/' . $relative), 0o775, true);
        }

        $file->moveTo($this->path . '/' . $relative);
        chmod($this->path . '/' . $relative, 0o600);

        return $relative;
    }
}
