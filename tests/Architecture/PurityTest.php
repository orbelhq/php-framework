<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use PhpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PurityTest extends TestCase
{
    private const string FOLDER = __DIR__ . '/../../src/';

    private const array PURE_NAMES = [
        'Domain/' => ['Attribute', 'LogicException', 'ReflectionClass'],
        'Domain/Error/' => ['Exception', 'Orbel\Domain\ShortName', 'Orbel\Domain\SnakeCase'],
        'Decimal/' => ['BcMath\Number', 'LogicException', 'Override', 'RoundingMode', 'RuntimeException', 'TypeError'],
    ];

    private const array PURE_FUNCTIONS = [
        'array_any', 'array_column', 'array_intersect_key', 'array_map', 'array_reduce', 'array_sum', 'count',
        'get_object_vars', 'is_int', 'is_numeric', 'is_string', 'is_subclass_of', 'preg_match', 'preg_replace', 'rtrim',
        'str_contains', 'str_repeat', 'str_starts_with', 'strlen', 'strrchr', 'strtolower', 'substr',
    ];

    /** An identifier starts with the time of its creation, and ends with chance. */
    private const array FUNCTIONS_OF_UUID7 = [
        'bin2hex', 'dechex', 'microtime', 'random_bytes', 'random_int', 'sprintf', 'substr',
    ];

    /** @param list<PhpToken> $tokens */
    #[DataProvider('files')]
    public function testImportsOnlyPureClasses(string $file, array $tokens): void
    {
        $allowed = self::PURE_NAMES[dirname($file) . '/'] ?? [];

        self::assertSame([], array_values(array_diff(self::imports($tokens), $allowed)), $file);
    }

    /** @param list<PhpToken> $tokens */
    #[DataProvider('files')]
    public function testCallsOnlyPureFunctions(string $file, array $tokens): void
    {
        $allowed = $file === 'Domain/Uuid7.php' ? self::FUNCTIONS_OF_UUID7 : self::PURE_FUNCTIONS;

        self::assertSame([], array_values(array_diff(self::calls($tokens), $allowed)), $file);
    }

    /** @param list<PhpToken> $tokens */
    #[DataProvider('files')]
    public function testNamesNothingByItsFullName(string $file, array $tokens): void
    {
        $forms = [T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];
        $full = array_filter($tokens, static fn(PhpToken $token): bool => $token->is($forms));

        self::assertSame([], array_column($full, 'text'), $file);
    }

    /** @return iterable<string, array{string, list<PhpToken>}> */
    public static function files(): iterable
    {
        foreach (array_keys(self::PURE_NAMES) as $folder) {
            yield from self::filesOf($folder);
        }
    }

    /** @return iterable<string, array{string, list<PhpToken>}> */
    private static function filesOf(string $folder): iterable
    {
        foreach (scandir(self::FOLDER . $folder) as $file) {
            if (str_ends_with($file, '.php')) {
                yield $folder . $file => [$folder . $file, self::tokens($folder . $file)];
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
            // After this word, `use` names a trait of the same folder.
            if ($token->is([T_CLASS, T_TRAIT])) {
                break;
            }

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
        $ofAClass = [
            T_ATTRIBUTE, T_FUNCTION, T_NEW, T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR,
        ];

        return $token->is(T_STRING) && $after?->text === '(' && $before?->is($ofAClass) !== true;
    }
}
