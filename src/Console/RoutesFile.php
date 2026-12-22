<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Data\Plural;
use Orbel\Filesystem\Files;
use RuntimeException;

/**
 * The code of a `routes/v{n}.php` file, to which `make:resource` and `make:api` add the routes of a domain: a function
 * of its own, and a line in the list `$domainRoutes`, whose functions the version runs.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RoutesFile
{
    private const string EMPTY = "<?php\n\ndeclare(strict_types=1);\n\nuse Orbel\\Routing\\Router;\n\n"
        . "return static function (Router \$router): void {\n};\n";

    private const string LIST_DOC = "/** The routes of each domain, one line per domain: its function is above. */\n";

    private const string LOOP = "    foreach (\$domainRoutes as \$routes) {\n        \$routes(\$router);\n    }\n";

    /** The function that a file without the list returns: what is before it, its docblock, its variables, its body. */
    private const string RETURNED = '~^(?<before>.*?\n)(?<doc>/\*\*(?:(?!\*/).)*\*/\n)?'
        . 'return (?:static )?function \(Router \$router\)(?: use \((?<uses>[^)]*)\))?: void \{(?<body>.*)\n\};\s*\z~s';

    /** The list, with what is before it and after it. */
    private const string LISTED = '~^(?<before>.*?\n)(?<doc>/\*\*(?:(?!\*/).)*\*/\n)?'
        . '\$domainRoutes = \[(?<list>.*?),?\s*\];\n(?<after>.*)\z~s';

    private function __construct(private string $code, public string $path) {}

    /**
     * The file of a version of the project, empty while the version has none.
     */
    public static function in(string $basePath, int $version): self
    {
        $path = sprintf('routes/v%d.php', $version);

        return new self(Files::read($basePath . '/' . $path) ?? self::EMPTY, $path);
    }

    /**
     * The variable of the function of a domain: `$orderLines` for `OrderLine`.
     */
    public static function variable(string $name): string
    {
        return '$' . Plural::of(lcfirst($name));
    }

    /**
     * The code of the file with the routes of a domain more.
     *
     * @param array<string, string> $values placeholder => value, for the `routes` stub
     *
     * @throws RuntimeException when the file does not end with the function it returns, or has the domain already
     */
    public function with(string $name, array $values): string
    {
        $this->assertFree($name);
        $file = $this->parts();
        $use = strtr('use App\\{{plural}}\\Interface\\{{name}}Controller;', $values);
        $listed = $file['list'] === '' ? '' : $file['list'] . ',';
        $list = sprintf("\$domainRoutes = [%s\n    %s,\n];\n", $listed, self::variable($name));
        $function = Stub::render('routes', $values) . "\n";

        return self::addUse($file['before'], $use) . $function . $file['doc'] . $list . $file['after'];
    }

    /**
     * @throws RuntimeException when the file does not end with the function it returns, or has the domain already
     */
    public function assertFree(string $name): void
    {
        $this->parts();

        if (str_contains($this->code, sprintf("\n%s = ", self::variable($name)))) {
            throw new RuntimeException(sprintf('%s already has %s.', $this->path, self::variable($name)));
        }
    }

    /**
     * What is before the list, its docblock, its lines, and what is after it.
     *
     * @return array{before: string, doc: string, list: string, after: string}
     *
     * @throws RuntimeException when the file does not end with the function it returns
     */
    private function parts(): array
    {
        if (preg_match(self::LISTED, $this->code, $match) !== 1) {
            return $this->unlisted();
        }

        ['before' => $before, 'doc' => $doc, 'list' => $list, 'after' => $after] = $match;

        return ['before' => $before, 'doc' => $doc, 'list' => $list, 'after' => $after];
    }

    /**
     * The parts of a file written before the list: an empty one goes before its function, which runs it.
     *
     * @return array{before: string, doc: string, list: string, after: string}
     *
     * @throws RuntimeException when the file does not end with the function it returns
     */
    private function unlisted(): array
    {
        if (preg_match(self::RETURNED, $this->code, $match) !== 1) {
            $message = '%s must end with "return static function (Router $router): void {...};".';

            throw new RuntimeException(sprintf($message, $this->path));
        }

        $function = self::running($match['uses'], rtrim($match['body']));

        return [
            'before' => $match['before'],
            'doc' => self::LIST_DOC,
            'list' => '',
            'after' => "\n" . $match['doc'] . $function,
        ];
    }

    /**
     * The function that runs the routes of its body, then those of the list.
     */
    private static function running(string $uses, string $body): string
    {
        $variables = ltrim(trim($uses, ", \n") . ', $domainRoutes', ', ');
        $signature = "return static function (Router \$router) use ({$variables}): void {";

        return $signature . ($body === '' ? "\n" : $body . "\n\n") . self::LOOP . "};\n";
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
