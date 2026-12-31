<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/** A page of `ai/` that shows files of `examples/shop`, each one under its path. */
final readonly class SkillPage
{
    private const string PAGES = __DIR__ . '/../../ai';

    private const string SHOP = __DIR__ . '/../../examples/shop/';

    private const string SHOWN_FILE = '~^(#+ `(?<path>\S+)`\n\n)```(?<language>\w+)\n.*?^```$~ms';

    private const string CONTENTS = '~(?:^- `\S+/\S+\.(?:php|sql)`\n)+~m';

    private function __construct(public string $file) {}

    /** @return list<self> */
    public static function all(): array
    {
        return array_map(static fn(string $file): self => new self($file), self::filesIn(self::PAGES, 'md'));
    }

    /** @return list<string> */
    private static function filesIn(string $folder, string $extension): array
    {
        $paths = [];

        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
        ) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === $extension) {
                $paths[] = $file->getPathname();
            }
        }

        sort($paths);

        return $paths;
    }

    public function name(): string
    {
        return substr($this->file, strlen(self::PAGES) + 1);
    }

    /** The same page, with each file as the shop has it now, and the list of these files. */
    public function text(): string
    {
        $page = (string) file_get_contents($this->file);
        preg_match_all(self::SHOWN_FILE, $page, $shown);
        $contents = implode('', array_map(static fn(string $path): string => "- `{$path}`\n", $shown['path']));
        $page = (string) preg_replace(self::CONTENTS, $contents, $page, 1);

        return (string) preg_replace_callback(
            self::SHOWN_FILE,
            static fn(array $file): string => "{$file[1]}```{$file['language']}\n" . self::file($file['path']) . '```',
            $page,
        );
    }

    private static function file(string $path): string
    {
        if (!is_file(self::SHOP . $path)) {
            throw new RuntimeException("The shop has no file {$path}.");
        }

        return (string) file_get_contents(self::SHOP . $path);
    }

    /** @return list<string> the blocks of PHP and SQL that show a part of a file, without their indentation */
    public function parts(): array
    {
        $page = (string) preg_replace(self::SHOWN_FILE, '', (string) file_get_contents($this->file));
        preg_match_all('~^```(?:php|sql)\n(.*?)^```$~ms', $page, $blocks);

        return array_map(self::withoutIndentation(...), $blocks[1]);
    }

    /** @return list<string> the methods and the attributes that the sentences name, such as `->guard(` */
    public function names(): array
    {
        $page = (string) preg_replace('~^```.*?^```$~ms', '', (string) file_get_contents($this->file));
        preg_match_all('~(?:->|::)[a-z]\w*\(|#\[[A-Z]\w*~', $page, $names);

        return array_values(array_unique($names[0]));
    }

    /** @return string all the code of the shop, without its indentation */
    public static function shop(): string
    {
        $files = [...self::filesIn(self::SHOP, 'php'), ...self::filesIn(self::SHOP, 'sql')];
        $contents = array_map(static fn(string $file): string => (string) file_get_contents($file), $files);

        return self::withoutIndentation(implode("\n", $contents));
    }

    private static function withoutIndentation(string $code): string
    {
        return (string) preg_replace('~^ +~m', '', $code);
    }
}
