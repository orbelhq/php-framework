<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use FilesystemIterator;
use Orbel\Domain\SnakeCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final readonly class Component
{
    private const string SOURCES = __DIR__ . '/../../src/';

    private function __construct(public string $name) {}

    /** @return list<self> each folder that has a `composer.json`, such as `Decimal` or `Http/Message` */
    public static function all(): array
    {
        $manifests = [
            ...(array) glob(self::SOURCES . '*/composer.json'),
            ...(array) glob(self::SOURCES . '*/*/composer.json'),
        ];
        $names = array_map(self::name(...), array_filter($manifests, is_string(...)));
        sort($names);

        return array_map(static fn(string $name): self => new self($name), $names);
    }

    public static function package(string $name): string
    {
        // The class that connects the folders is in none of them.
        return $name === 'CompositionRoot'
            ? 'orbel/framework'
            : 'orbel/' . str_replace(['_', '/'], '-', SnakeCase::of($name));
    }

    private static function name(string $manifest): string
    {
        return substr(dirname($manifest), strlen(self::SOURCES));
    }

    /** @return list<string> what its `composer.json` requires */
    public function requirements(): array
    {
        return Manifest::read("src/{$this->name}/composer.json")->requirements();
    }

    /** @return list<string> what its code names of the core: another folder, or a class that is in none */
    public function neighbours(): array
    {
        $contents = static fn(string $file): string => (string) file_get_contents(self::SOURCES . $file);
        $code = implode('', array_map($contents, $this->files()));
        preg_match_all('/\bOrbel((?:\\\\[A-Z]\w*)+)/', $code, $named);
        $names = [...array_map(self::folder(...), array_unique($named[1])), ...$this->insideNamedIn($code)];
        sort($names);

        return array_values(array_diff(array_unique($names), [$this->name]));
    }

    private static function folder(string $class): string
    {
        $path = substr(strtr($class, '\\', '/'), 1);
        $holdsIt = static fn(string $name): bool => str_starts_with("{$path}/", "{$name}/");

        return array_find(array_reverse(array_column(self::all(), 'name')), $holdsIt) ?? $path;
    }

    /** @return list<string> the folders inside this one that its code names without an import: `ApiKeys\ApiKeys` */
    private function insideNamedIn(string $code): array
    {
        $isNamed = static fn(string $name): bool
            => preg_match('/(?<![\\\\\w])' . basename($name) . '\\\\[A-Z]/', $code) === 1;

        return array_values(array_filter($this->inside(), $isNamed));
    }

    /** @return list<string> the ones that have their own `composer.json`, such as `Security/ApiKeys` for `Security` */
    private function inside(): array
    {
        $names = array_column(self::all(), 'name');

        return array_values(array_filter($names, fn(string $name): bool => str_starts_with($name, "{$this->name}/")));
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

        $inside = $this->inside();
        $isApart = static fn(string $file): bool
            => array_any($inside, static fn(string $name): bool => str_starts_with($file, "{$name}/"));

        return array_values(array_filter($files, static fn(string $file): bool => !$isApart($file)));
    }
}
