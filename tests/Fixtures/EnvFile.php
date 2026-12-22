<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Config\Env;
use RuntimeException;

/**
 * A `.env` file of the temporary folder, its links resolved, as the folder that its relative paths start from.
 */
final class EnvFile
{
    public static function folder(): string
    {
        $folder = realpath(sys_get_temp_dir());

        return $folder === false ? throw new RuntimeException('The temporary folder cannot be read.') : $folder;
    }

    public static function write(string $contents): string
    {
        $file = tempnam(self::folder(), 'orbel-env-');

        if ($file === false) {
            throw new RuntimeException('The temporary .env cannot be created.');
        }

        file_put_contents($file, $contents);

        return $file;
    }

    /**
     * The environment of such a file, removed once read.
     */
    public static function load(string $contents): Env
    {
        $file = self::write($contents);

        try {
            return Env::load($file);
        } finally {
            unlink($file);
        }
    }
}
