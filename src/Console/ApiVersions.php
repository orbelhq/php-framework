<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use PhpToken;
use RuntimeException;

/**
 * The versions that `bootstrap/app.php` opens, `->versions(2)`, and those that it deprecates. The commands write these
 * calls, and leave the rest of the file as it is.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ApiVersions
{
    /** The file, from the project. */
    public const string FILE = 'bootstrap/app.php';

    private const string OPENED = '/->versions\(\s*(\d+)\s*\)/';

    private const string START = '/=> \$app\b/';

    /** The start of a chain on a single line, to which a call per line is preferred. */
    private const string INLINE = '/=> \$app->/';

    public function __construct(private string $basePath) {}

    /**
     * The last version that the API opens: 1 when the file names none.
     */
    public function last(): int
    {
        return preg_match(self::OPENED, self::code($this->contents()), $match) === 1 ? (int) $match[1] : 1;
    }

    /**
     * The contents of the file that opens the versions up to this one, for `write()`.
     *
     * @throws RuntimeException when the file is not written as Orbel writes it
     */
    public function opening(int $last): string
    {
        $call = sprintf('->versions(%d)', $last);
        $contents = $this->contents();
        $contents = self::replace(self::INLINE, "=> \$app\n    ->", $contents) ?? $contents;

        return self::replace(self::OPENED, $call, $contents)
            ?? self::replace(self::START, "=> \$app\n    " . $call, $contents)
            ?? throw new RuntimeException(sprintf(
                '%s does not return static fn(Application $app): Application => $app...: nothing was written.',
                self::FILE,
            ));
    }

    /**
     * The contents of the file that deprecates a version, since today unless it was before, for `write()`.
     *
     * @throws RuntimeException when the API does not open the version, or the file is not written as Orbel writes it
     */
    public function deprecating(int $version, ?string $sunset): string
    {
        $last = $this->last();
        $contents = $version <= $last
            ? $this->opening($last)
            : throw new RuntimeException(sprintf('The last version is %d: nothing was written.', $last));
        $earlier = sprintf("/\s*->deprecate\(\s*%d,\s*'(\d{4}-\d\d-\d\d)'[^)]*\)/", $version);
        $since = preg_match($earlier, self::code($contents), $match) === 1 ? $match[1] : gmdate('Y-m-d');
        $dates = $since . ($sunset === null ? '' : "', '" . $sunset);
        $call = sprintf("->versions(%d)\n    ->deprecate(%d, '%s')", $last, $version, $dates);
        $others = self::replace($earlier, '', $contents) ?? $contents;
        self::refuseOther($version, $since, $others);

        return (string) self::replace(self::OPENED, $call, $others);
    }

    /**
     * @return string the file, from the project
     */
    public function write(string $contents): string
    {
        Files::write($this->basePath . '/' . self::FILE, $contents);

        return self::FILE;
    }

    /**
     * @throws RuntimeException when the file still deprecates the version, in a form that the command cannot read: the
     *     two calls would contradict each other
     */
    private static function refuseOther(int $version, string $since, string $contents): void
    {
        if (preg_match(sprintf('/->deprecate\(\s*(?:version:\s*)?%d\b/', $version), self::code($contents)) === 1) {
            throw new RuntimeException(sprintf(
                "%s deprecates version %d in another form than ->deprecate(%2\$d, '%s'): nothing was written.",
                self::FILE,
                $version,
                $since,
            ));
        }
    }

    /**
     * Replaces the first match in the code, null without a match.
     */
    private static function replace(string $pattern, string $by, string $contents): ?string
    {
        return preg_match($pattern, self::code($contents), $match, PREG_OFFSET_CAPTURE) === 1
            ? substr_replace($contents, $by, $match[0][1], strlen($match[0][0]))
            : null;
    }

    /**
     * The contents with a space for each byte of a comment: a call that a comment shows is none.
     */
    private static function code(string $contents): string
    {
        return implode('', array_map(
            static fn(PhpToken $token): string => $token->is([T_COMMENT, T_DOC_COMMENT])
                ? str_repeat(' ', strlen($token->text))
                : $token->text,
            PhpToken::tokenize($contents),
        ));
    }

    /**
     * @throws RuntimeException out of a project
     */
    private function contents(): string
    {
        return Files::read($this->basePath . '/' . self::FILE) ?? throw new RuntimeException(sprintf(
            'There is no %s here: run the command at the root of the project.',
            self::FILE,
        ));
    }
}
