<?php

declare(strict_types=1);

namespace Orbel\Console;

use RuntimeException;

/**
 * The code of a `routes/v{n}.php` file, to which `make:resource` and `make:api` add the routes of a domain: a function
 * before the one that the file returns, and its call in that one.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RoutesFile
{
    private const string EMPTY = "<?php\n\ndeclare(strict_types=1);\n\nuse Orbel\\Routing\\Router;\n\n"
        . "return static function (Router \$router): void {\n};\n";

    /** The function that the file returns, with its docblock: what is before it, the variables it uses, its body. */
    private const string RETURNED = '~^(?<before>.*?\n)(?<doc>/\*\*(?:(?!\*/).)*\*/\n)?'
        . 'return (?:static )?function \(Router \$router\)(?: use \((?<uses>[^)]*)\))?: void \{(?<body>.*)\n\};\s*\z~s';

    private function __construct(private string $code, private int $version) {}

    /**
     * @param ?string $code the code of the file, or null when the version has none yet
     */
    public static function of(?string $code, int $version): self
    {
        return new self($code ?? self::EMPTY, $version);
    }

    /**
     * The code of the file with the routes of a domain more.
     *
     * @param array<string, string> $values placeholder => value, for the `routes` stub
     *
     * @throws RuntimeException when the file does not end with the function it returns, or has the domain already
     */
    public function with(array $values): string
    {
        $file = $this->parts();
        $function = Stub::render('routes', $values);
        $variable = $this->unused(explode(' ', $function)[0]);
        $use = strtr('use App\\{{plural}}\\Interface\\{{name}}Controller;', $values);
        $uses = self::uses([...self::names($file['uses']), $variable]);
        $signature = "return static function (Router \$router) use ({$uses}): void {";
        $body = rtrim($file['body']) . self::gap($file['body']) . "    {$variable}(\$router);";

        return self::addUse($file['before'], $use) . $function . "\n" . $file['doc'] . $signature . $body . "\n};\n";
    }

    /**
     * @throws RuntimeException when the file has a function of this name already
     */
    private function unused(string $variable): string
    {
        return str_contains($this->code, "\n{$variable} = ")
            ? throw new RuntimeException(sprintf('routes/v%d.php already has %s.', $this->version, $variable))
            : $variable;
    }

    /**
     * @return array{before: string, doc: string, uses: string, body: string}
     */
    private function parts(): array
    {
        $message = 'routes/v%d.php must end with "return static function (Router $router): void {...};".';

        if (preg_match(self::RETURNED, $this->code, $match) !== 1) {
            throw new RuntimeException(sprintf($message, $this->version));
        }

        ['before' => $before, 'doc' => $doc, 'uses' => $uses, 'body' => $body] = $match;

        return ['before' => $before, 'doc' => $doc, 'uses' => $uses, 'body' => $body];
    }

    /**
     * @return list<string> the variables of a `use (...)`
     */
    private static function names(string $uses): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $uses)), static fn(string $name): bool
            => $name !== ''));
    }

    /**
     * The variables of a `use (...)`, on one line when it fits in 120 characters.
     *
     * @param list<string> $names
     */
    private static function uses(array $names): string
    {
        $line = implode(', ', $names);

        return strlen($line) <= 64 ? $line : "\n    " . implode(",\n    ", $names) . ",\n";
    }

    /**
     * What separates the calls: a line break, and a blank line after a route written in the function.
     */
    private static function gap(string $body): string
    {
        return preg_match('/^\s*\z|\n    \$\w+\(\$router\);\s*\z/', $body) === 1 ? "\n" : "\n\n";
    }

    /**
     * Adds a `use` line to the block of imports, kept in alphabetical order.
     */
    private static function addUse(string $code, string $use): string
    {
        preg_match('/^(?:use [^;]+;\n)+/m', $code, $block);
        $imports = $block[0] ?? '';
        $lines = array_unique([...explode("\n", trim($imports)), $use]);
        sort($lines);

        return $imports === '' ? $code : str_replace($imports, implode("\n", $lines) . "\n", $code);
    }
}
