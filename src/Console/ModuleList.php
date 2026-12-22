<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use RuntimeException;

/**
 * The map of the modules in the `phpstan.neon.dist` of a project, `orbel.modules`: the generators add a new module to
 * it, which uses no other one, and leave the rest of the file as it is. They edit the map that Orbel writes, `modules:`
 * first under `parameters.orbel`, after its comments, with `[]` or one module a line below it; any other shape is
 * left to the developer.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ModuleList
{
    /** The file, from the project. */
    public const string FILE = 'phpstan.neon.dist';

    /**
     * `parameters:` at the root, its keys before `orbel:`, `orbel:`, its comments, then `modules: []` or `modules:` and
     * its lines: blank, comments, or indented further. The groups: the indent of `orbel:`, the line ending, the
     * indent of `modules:`, then ` []` or its lines.
     */
    private const string MAP = '/^parameters:[ \t]*\r?\n(?:[ \t]*(?:#[^\r\n]*)?\r?\n)*(?=( +)[^ \r\n])'
        . '(?:\1[^ #\r\n][^\r\n]*\r?\n(?:\1 [^\r\n]*\r?\n|[ \t]*(?:#[^\r\n]*)?\r?\n)*)*?'
        . '\1orbel:[ \t]*(\r?\n)(?:\1 +#[^\r\n]*\r?\n)*(\1 +)modules:'
        . '( \[\]|(?:\r?\n(?:[ \t]*(?:#[^\r\n]*)?(?=\r?\n)|\3 +[^\r\n]*))+)(?=\r?$)/m';

    private const string REFUSED = '%s cannot list %s: write "modules:" first under parameters.orbel, with [] or one '
        . 'module a line, and "%2$s: []" in it.';

    public function __construct(private string $basePath) {}

    /**
     * The contents of the file once its map lists a module, `App\Products: []` for `Products`, as its first one; null
     * when the map lists it already.
     *
     * @throws RuntimeException when the map is not written as Orbel writes it, or the file is missing
     * @throws FilesystemException when the file exists and cannot be read
     */
    public function with(string $folder): ?string
    {
        $module = 'App\\' . $folder;
        $contents = Files::read($this->basePath . '/' . self::FILE) ?? '';
        [[$map, $start], , [$eol], [$indent, $at], [$rest]] = self::map($contents, $module);

        if (self::lists($rest, $module)) {
            return null;
        }

        $entry = sprintf('%s%s%s: []', $eol, self::indent($rest, $indent), $module);
        $listing = $indent . 'modules:' . $entry . ltrim($rest, ' []');

        return substr_replace($contents, $listing, $at, $start + strlen($map) - $at);
    }

    /**
     * @param ?string $contents the contents of {@see with()}
     *
     * @return list<string> the file when it was written, from the project
     *
     * @throws FilesystemException when it cannot be written
     */
    public function write(?string $contents): array
    {
        if ($contents === null) {
            return [];
        }

        Files::write($this->basePath . '/' . self::FILE, $contents);

        return [self::FILE];
    }

    /**
     * The map of the file and its groups, each with its offset.
     *
     * @return array{array{string, int}, array{string, int}, array{string, int}, array{string, int}, array{string, int}}
     *
     * @throws RuntimeException when the file has no map, or more than one, written as Orbel writes it
     */
    private static function map(string $contents, string $module): array
    {
        $count = preg_match_all(self::MAP, $contents, $maps, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        if ($count !== 1) {
            throw new RuntimeException(sprintf(self::REFUSED, self::FILE, $module));
        }

        return $maps[0];
    }

    /**
     * Whether the lines of the map list the module: bare, between single quotes, or between double quotes, where
     * NEON doubles its backslashes.
     */
    private static function lists(string $lines, string $module): bool
    {
        $bare = preg_quote($module, '/');
        $doubled = preg_quote(str_replace('\\', '\\\\', $module), '/');

        return preg_match(sprintf('/^[ \t]*(?:%1$s|\'%1$s\'|"%2$s")[ \t]*:/m', $bare, $doubled), $lines) === 1;
    }

    /**
     * The indent of the modules: that of the first one, or four spaces further than `modules:` when there is none.
     */
    private static function indent(string $lines, string $modules): string
    {
        return preg_match('/\n( +)[^ \t#\r\n]/', $lines, $first) === 1 ? $first[1] : $modules . '    ';
    }
}
