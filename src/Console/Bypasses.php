<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use PhpToken;

/**
 * Finds what turns a check of `orbel check` off: a comment that silences PHPStan, PHP-CS-Fixer, the coverage, the
 * mutation tests or the duplication check, a skipped or conditional test, a test that asserts nothing, a setting
 * or a link to a folder that hides code from a tool, or a map of modules that is wrong ({@see ProjectSettings}). No
 * justification makes one acceptable: fix the code instead.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Bypasses
{
    /** Words that, in a comment, turn a check off. */
    private const array COMMENTS = [
        '@phpstan-ignore', 'phpcs:', '@codeCoverageIgnore', '@infection-ignore', '@psalm-suppress',
        '@php-cs-fixer-ignore', 'jscpd:ignore', '@requires', '@coversNothing', '@doesNotPerformAssertions',
    ];

    /**
     * A call or an attribute that skips a test, runs it only under a condition, accepts a test without assertions,
     * counts an assertion that was not made, hides deprecations or the errors of PHP, or hides code from the coverage.
     * PHP reads names of functions and classes in any case, and so do they.
     */
    private const string NAMES = '/(?:^|\\\\)(markTestSkipped|markTestIncomplete|CodeCoverageIgnore|CoversNothing'
        . '|DoesNotPerformAssertions|expectNotToPerformAssertions|addToAssertionCount|IgnoreDeprecations'
        . '|IgnorePhpunitDeprecations|WithoutErrorHandler|Requires(?:Php|PhpExtension|Phpunit|PhpunitExtension'
        . '|OperatingSystem|OperatingSystemFamily|Function|Method|Setting|EnvironmentVariable))$/i';

    /** The settings that turn a check off, by configuration file: what they do, then how to find them. */
    private const array SETTINGS = [
        'phpunit.xml.dist' => ['a path left out of the tests or the coverage' => '/<exclude\b/'],
        'phpunit.xml' => ['a path left out of the tests or the coverage' => '/<exclude\b/'],
        'infection.json5' => ['an ignored mutant' => '/\bignore/', 'a mutator turned off' => '/:\s*false\b/'],
        'psalm-taint.xml' => ['an ignored issue or file' => '/<(?:issueHandlers|ignoreFiles)\b/'],
        'composer.json' => ['an ignored security advisory' => '/"audit"\s*:\s*\{[^}]*"ignore"/'],
    ];

    private const string NAME = 'a name that is not UTF-8 or holds a backslash, which the tools cannot be given';

    private const string FOLDER_LINK = 'a link to a folder, which hides its files from the check';

    private const string STRAY = 'is out of the folders of a project: src/ holds the domains, bootstrap/ what they '
        . 'share, with its middleware/, then database/, public/ and tests/';

    private const string FORMER = 'is the layer Interfaces of its domain: rename the folder to Interfaces/, or the '
        . 'rules of the layers do not read it';

    public function __construct(private ProjectCode $code, private ProjectSettings $settings) {}

    /**
     * @return list<string> one line for each bypass: the file, its line when it has one, and what it turns off
     *
     * @throws FilesystemException when a folder cannot be listed or a file cannot be read
     */
    public function find(): array
    {
        $files = $this->code->files();
        $code = array_merge(...array_map($this->inCodeFile(...), $files));
        $settingsFiles = array_filter(array_keys(self::SETTINGS), $this->exists(...));
        $settings = array_merge(...array_map($this->inSettingsFile(...), $settingsFiles));
        $links = array_map(self::folderLink(...), $this->code->folderLinks());
        $names = array_map(self::nameOf(...), array_filter($files, self::isUnreadable(...)));

        return [...$code, ...$settings, ...$links, ...$names, ...$this->misplaced(), ...$this->settings->bypasses()];
    }

    /**
     * @return list<string> one line for each file or folder that no rule reads where it is
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    private function misplaced(): array
    {
        return [
            ...array_map(static fn(string $file): string => $file . ' ' . self::STRAY, $this->code->strays()),
            ...array_map(static fn(string $name): string => $name . ' ' . self::FORMER, $this->code->formerLayers()),
        ];
    }

    /**
     * Whether the tools could not be given this name: one that is not UTF-8, or that holds a `\`, which PHPStan reads
     * as a separator of folders.
     */
    private static function isUnreadable(string $file): bool
    {
        return !mb_check_encoding($file, 'UTF-8') || str_contains($file, '\\');
    }

    private static function nameOf(string $file): string
    {
        return mb_scrub($file, 'UTF-8') . ' ' . self::NAME;
    }

    private static function folderLink(string $link): string
    {
        return $link . ' ' . self::FOLDER_LINK;
    }

    private function exists(string $file): bool
    {
        return is_file($this->code->basePath . '/' . $file);
    }

    /**
     * @return array<int, string>
     */
    private function inCodeFile(string $file): array
    {
        return self::inCode($file, $this->contents($file));
    }

    /**
     * @return array<int, string>
     */
    private function inSettingsFile(string $file): array
    {
        return self::inSettings($file, $this->contents($file));
    }

    private function contents(string $file): string
    {
        return Files::contents($this->code->basePath . '/' . $file);
    }

    /**
     * @return array<int, string>
     */
    private static function inCode(string $file, string $code): array
    {
        /** @var list<PhpToken> $tokens */
        $tokens = PhpToken::tokenize($code);
        $found = array_filter(array_map(self::bypassOf(...), $tokens), is_string(...));

        return array_map(static fn(string $bypass): string => $file . ':' . $bypass, $found);
    }

    /**
     * @return string|null the line of the token and what it turns off, or null when it is harmless
     */
    private static function bypassOf(PhpToken $token): ?string
    {
        $bypass = match (true) {
            $token->is([T_COMMENT, T_DOC_COMMENT]) => self::silencer($token->text),
            default => self::skip($token->text),
        };

        return $bypass === null ? null : $token->line . ' ' . $bypass;
    }

    private static function silencer(string $comment): ?string
    {
        return array_find(self::COMMENTS, static fn(string $word): bool => str_contains($comment, $word));
    }

    private static function skip(string $name): ?string
    {
        return preg_match(self::NAMES, $name, $match) === 1 ? $match[1] : null;
    }

    /**
     * @return array<int, string> the file, the line and the name of each setting that turns a check off
     */
    private static function inSettings(string $file, string $contents): array
    {
        $found = [];

        foreach (self::SETTINGS[$file] as $name => $pattern) {
            if (preg_match($pattern, $contents, $match, PREG_OFFSET_CAPTURE) === 1) {
                $line = substr_count($contents, "\n", 0, $match[0][1]) + 1;
                $found[] = sprintf('%s:%d %s', $file, $line, $name);
            }
        }

        return $found;
    }
}
