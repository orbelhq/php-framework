<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final readonly class Component
{
    private const string SOURCES = __DIR__ . '/../../src/';

    private function __construct(public string $name) {}

    /** @return list<self> */
    public static function all(): array
    {
        $folders = (array) glob(self::SOURCES . '*', GLOB_ONLYDIR);
        $names = array_map(basename(...), array_filter($folders, is_string(...)));

        return array_map(static fn(string $name): self => new self($name), array_values($names));
    }

    public static function package(string $name): string
    {
        return 'orbel/' . strtolower($name);
    }

    /** @return list<string> what its `composer.json` requires */
    public function requirements(): array
    {
        return Manifest::read("src/{$this->name}/composer.json")->requirements();
    }

    /** @return list<string> the other folders that its code names */
    public function neighbours(): array
    {
        $names = [];

        foreach ($this->files() as $file) {
            preg_match_all('/\bOrbel\\\\(\w+)/', (string) file_get_contents(self::SOURCES . $file), $found);
            $names = [...$names, ...$found[1]];
        }

        $others = array_diff(array_unique($names), [$this->name]);
        sort($others);

        return $others;
    }

    /** @return list<string> */
    public function classes(): array
    {
        $names = array_map(static fn(string $file): string => substr($file, 0, -strlen('.php')), $this->files());

        return array_map(static fn(string $name): string => 'Orbel\\' . strtr($name, '/', '\\'), $names);
    }

    /** @return list<string> such as `Domain/Error/Invalid.php` */
    private function files(): array
    {
        $folder = new RecursiveDirectoryIterator(self::SOURCES . $this->name, FilesystemIterator::SKIP_DOTS);
        $files = [];

        foreach (new RecursiveIteratorIterator($folder) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $files[] = substr($file->getPathname(), strlen(self::SOURCES));
            }
        }

        return $files;
    }
}
