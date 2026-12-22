<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use PhpToken;

/**
 * Finds what turns a check of `orbel check` off: a comment that silences PHPStan, PHP-CS-Fixer, the coverage, the
 * mutation tests or the duplication check, a skipped or conditional test, a test that asserts nothing, a setting
 * that hides code from a tool, or PHPStan settings below those required ({@see PhpstanSettings}). No justification
 * makes one acceptable: fix the code instead.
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
        '.php-cs-fixer.dist.php' => self::STYLE,
        '.php-cs-fixer.php' => self::STYLE,
        'psalm-taint.xml' => ['an ignored issue or file' => '/<(?:issueHandlers|ignoreFiles)\b/'],
        'composer.json' => ['an ignored security advisory' => '/"audit"\s*:\s*\{[^}]*"ignore"/'],
    ];

    private const array STYLE = ['a path left out of the style' => '/->(?:notPath|notName|exclude)\(/'];

    /** Folders that hold no code of the project. */
    private const array OUTSIDE = ['.git', 'build', 'node_modules', 'storage', 'vendor'];

    public function __construct(private string $basePath, private PhpstanSettings $phpstan) {}

    /**
     * @return list<string> one line for each bypass: the file, the line and what it turns off
     *
     * @throws FilesystemException when a folder cannot be listed or a file cannot be read
     */
    public function find(): array
    {
        $files = array_filter($this->files(), self::isInspected(...));

        return [...array_merge(...array_map($this->inFile(...), $files)), ...$this->phpstan->bypasses()];
    }

    /**
     * @return list<string> the files of the project, by path from its folder
     */
    private function files(): array
    {
        $list = fn(): array|false => scandir($this->basePath);
        $names = array_diff(Files::attempt($list, 'list the project'), ['.', '..', ...self::OUTSIDE]);

        return array_merge(...array_map($this->filesUnder(...), $names));
    }

    /**
     * @return list<string> the file of this name, or the files of the folder of this name
     */
    private function filesUnder(string $name): array
    {
        $path = $this->basePath . '/' . $name;
        $inFolder = static fn(string $file): string => $name . '/' . $file;

        return is_dir($path) ? array_map($inFolder, Folders::files($path)) : [$name];
    }

    private static function isInspected(string $file): bool
    {
        return str_ends_with($file, '.php') || isset(self::SETTINGS[$file]);
    }

    /**
     * @return list<string>
     */
    private function inFile(string $file): array
    {
        $contents = Files::contents($this->basePath . '/' . $file);
        $code = str_ends_with($file, '.php') ? self::inCode($file, $contents) : [];

        return [...$code, ...self::inSettings($file, $contents)];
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
     * @return array<int, string>
     */
    private static function inSettings(string $file, string $contents): array
    {
        $settings = self::SETTINGS[$file] ?? [];
        $line = static fn(string $pattern, string $name): ?string => self::setting($file, $contents, $pattern, $name);

        return array_filter(array_map($line, $settings, array_keys($settings)), is_string(...));
    }

    /**
     * The file, the line and the name of the setting, or null when the file does not have it.
     */
    private static function setting(string $file, string $contents, string $pattern, string $name): ?string
    {
        if (preg_match($pattern, $contents, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        return sprintf('%s:%d %s', $file, substr_count($contents, "\n", 0, $match[0][1]) + 1, $name);
    }
}
