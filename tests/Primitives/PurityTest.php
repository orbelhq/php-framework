<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use PhpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The business of a project can use this folder only, so it reaches nothing outside of PHP itself. */
final class PurityTest extends TestCase
{
    private const string FOLDER = __DIR__ . '/../../src/Primitives/';

    private const array PURE_NAMES = [
        'DateTimeImmutable', 'DateTimeZone', 'DomainException', 'LogicException', 'Override', 'RoundingMode',
    ];

    private const array PURE_FUNCTIONS = [
        'abs', 'array_map', 'checkdate', 'filter_var', 'intdiv', 'preg_match', 'range', 'sprintf', 'str_pad', 'strlen',
    ];

    /** Decided by the rules: an identifier starts with the time of its creation, and ends with chance. */
    private const array FUNCTIONS_OF_UUID7 = ['bin2hex', 'dechex', 'microtime', 'random_bytes', 'random_int', 'sprintf', 'substr'];

    /** @param list<PhpToken> $tokens */
    #[DataProvider('files')]
    public function testImportsOnlyPureClasses(string $file, array $tokens): void
    {
        self::assertSame([], array_values(array_diff(self::imports($tokens), self::PURE_NAMES)), $file);
    }

    /** @param list<PhpToken> $tokens */
    #[DataProvider('files')]
    public function testCallsOnlyPureFunctions(string $file, array $tokens): void
    {
        $allowed = $file === 'Uuid7.php' ? self::FUNCTIONS_OF_UUID7 : self::PURE_FUNCTIONS;

        self::assertSame([], array_values(array_diff(self::calls($tokens), $allowed)), $file);
    }

    /** @param list<PhpToken> $tokens */
    #[DataProvider('files')]
    public function testNamesNothingByItsFullName(string $file, array $tokens): void
    {
        $full = array_filter($tokens, static fn(PhpToken $token): bool => $token->is([T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE]));

        self::assertSame([], array_column($full, 'text'), $file);
    }

    /** @return iterable<string, array{string, list<PhpToken>}> */
    public static function files(): iterable
    {
        foreach (scandir(self::FOLDER) as $file) {
            if (str_ends_with($file, '.php')) {
                yield $file => [$file, self::tokens($file)];
            }
        }
    }

    /** @return list<PhpToken> */
    private static function tokens(string $file): array
    {
        $tokens = PhpToken::tokenize((string) file_get_contents(self::FOLDER . $file));

        return array_values(array_filter($tokens, static fn(PhpToken $token): bool => !$token->isIgnorable()));
    }

    /**
     * @param list<PhpToken> $tokens
     * @return list<string>
     */
    private static function imports(array $tokens): array
    {
        $imports = [];

        foreach ($tokens as $place => $token) {
            if ($token->is(T_USE)) {
                $imports[] = $tokens[$place + 1]->text ?? '';
            }
        }

        return $imports;
    }

    /**
     * @param list<PhpToken> $tokens
     * @return list<string>
     */
    private static function calls(array $tokens): array
    {
        $calls = [];

        foreach ($tokens as $place => $token) {
            if (self::isCall($token, $tokens[$place - 1] ?? null, $tokens[$place + 1] ?? null)) {
                $calls[] = $token->text;
            }
        }

        return array_values(array_unique($calls));
    }

    private static function isCall(PhpToken $token, ?PhpToken $before, ?PhpToken $after): bool
    {
        $belongsToAClass = $before?->is([T_FUNCTION, T_NEW, T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]);

        return $token->is(T_STRING) && $after?->text === '(' && $belongsToAClass !== true;
    }
}
