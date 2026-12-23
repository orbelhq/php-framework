<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;

/**
 * A copy of `tests/Fixtures/Shop` whose migrations are written in the SQL of a server.
 */
final readonly class ServerShop
{
    private const array BOOTSTRAP = ['/bootstrap/app.php', '/bootstrap/routes.php'];

    private const string MIGRATION = '/database/migrations/0001_create_books.sql';

    private const array ID = [
        'mysql' => 'BIGINT AUTO_INCREMENT PRIMARY KEY',
        'pgsql' => 'BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY',
    ];

    private const string COPIES = 'CREATE TABLE copies (book_id BIGINT, FOREIGN KEY (book_id) REFERENCES books (id));';

    public string $folder;

    public function __construct(string $driver)
    {
        $this->folder = sys_get_temp_dir() . '/orbel-shop-' . bin2hex(random_bytes(6));
        $books = Files::contents(__DIR__ . '/Shop' . self::MIGRATION);
        $books = str_replace('INTEGER PRIMARY KEY AUTOINCREMENT', self::ID[$driver] ?? '', $books);

        foreach (self::BOOTSTRAP as $file) {
            $this->write($file, Files::contents(__DIR__ . '/Shop' . $file));
        }

        $this->write(self::MIGRATION, $books . self::COPIES);
    }

    private function write(string $file, string $contents): void
    {
        Folders::create(dirname($this->folder . $file), Folders::PRIVATE_FOLDER);
        Files::write($this->folder . $file, $contents);
    }

    public function remove(): void
    {
        Folders::remove($this->folder);
    }
}
