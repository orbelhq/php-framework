<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Http\Json;
use Orbel\Routing\OpenApi;
use RuntimeException;

/**
 * Design first: turns the resources of an OpenAPI document into domains and routes. Each `POST /v1/products`
 * with a JSON body becomes `src/Products/` (model, repository, resource, controller) and its five routes in
 * `routes/v1.php`, with the rules of the body. An existing domain is left as it is.
 */
final readonly class MakeApiCommand implements Command
{
    private const PATH = '#^/v(\d+)/([a-z][a-z0-9_]*)s$#';

    public function __construct(private string $basePath) {}

    public function name(): string
    {
        return 'make:api';
    }

    public function description(): string
    {
        return 'Create the domains and routes of an OpenAPI document: orbel make:api openapi.json';
    }

    public function run(Arguments $arguments, Output $output): int
    {
        $file = $arguments->first() ?? 'openapi.json';
        $path = str_starts_with($file, '/') ? $file : $this->basePath . '/' . $file;

        if (!is_file($path)) {
            throw new InvalidArgumentException(sprintf('No OpenAPI document at "%s" (JSON).', $file));
        }

        $result = ['created' => [], 'skipped' => []];
        $resources = new MakeResourceCommand($this->basePath);

        foreach (self::resources(Json::decode((string) file_get_contents($path))) as [$version, $name, $rules]) {
            if (is_dir(sprintf('%s/src/%ss', $this->basePath, $name))) {
                $result['skipped'][] = $name;

                continue;
            }

            $resources->write($name, $rules);
            $this->addRoutes($version, ...MakeResourceCommand::routes($name, $rules));
            $result['created'][] = $name;
        }

        $text = sprintf('Created: %s', $result['created'] === [] ? 'nothing' : implode(', ', $result['created']));
        $text .= $result['skipped'] === [] ? '' : sprintf(' (already there: %s)', implode(', ', $result['skipped']));
        $output->result($arguments, $result, $text);

        return 0;
    }

    /**
     * @param array<mixed> $document
     *
     * @return list<array{int, string, array<string, string>}> version, model name and rules of each resource
     */
    private static function resources(array $document): array
    {
        $resources = [];

        foreach (is_array($document['paths'] ?? null) ? $document['paths'] : [] as $path => $item) {
            $schema = self::dig($item, ['post', 'requestBody', 'content', 'application/json', 'schema']);

            if (preg_match(self::PATH, (string) $path, $match) === 1 && is_array($schema)) {
                $name = str_replace(' ', '', ucwords(str_replace('_', ' ', $match[2])));
                $resources[] = [(int) $match[1], $name, OpenApi::rules($schema)];
            }
        }

        return $resources;
    }

    /**
     * @param list<string> $keys
     */
    private static function dig(mixed $value, array $keys): mixed
    {
        foreach ($keys as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }

    private function addRoutes(int $version, string $use, string $routes): void
    {
        $file = sprintf('%s/routes/v%d.php', $this->basePath, $version);
        $code = is_file($file) ? (string) file_get_contents($file) : "<?php\n\ndeclare(strict_types=1);\n\n"
            . "use Orbel\\Routing\\Router;\n\n/** @var Router \$router */\n";
        $code = self::addUse($code, $use);

        if (@file_put_contents($file, rtrim($code) . "\n\n" . $routes . "\n") === false) {
            throw new RuntimeException(sprintf('Cannot write routes/v%d.php.', $version));
        }
    }

    /**
     * Adds a `use` line to the block of imports, kept in alphabetical order.
     */
    private static function addUse(string $code, string $use): string
    {
        preg_match('/^(?:use [^;]+;\n)+/m', $code, $block, PREG_OFFSET_CAPTURE);
        $lines = [...explode("\n", trim($block[0][0] ?? '')), $use];
        sort($lines);
        $lines = array_filter($lines, static fn(string $line): bool => $line !== '');
        $imports = implode("\n", array_unique($lines)) . "\n";

        return isset($block[0]) ? substr_replace($code, $imports, $block[0][1], strlen($block[0][0])) : $code;
    }
}
