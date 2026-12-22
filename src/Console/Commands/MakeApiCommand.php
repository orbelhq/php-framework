<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\ApiDocument;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\DomainFiles;
use Orbel\Console\Output;
use Orbel\Data\Plural;
use Orbel\Http\Json;
use Orbel\Routing\OpenApi;
use Override;

/**
 * Design first: turns the resources of an OpenAPI document into domains and routes. Each `POST /v1/products`
 * with a JSON body becomes `src/Products/`, a module with its façade and its four layers, and the function of its
 * routes in `routes/v1.php`, with the rules of the body: the routes of the operations that the document declares on
 * `/v1/products` and `/v1/products/{id}`. An existing domain is left as it is.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 *
 * @phpstan-import-type ApiResource from ApiDocument
 */
final readonly class MakeApiCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'make:api';
    }

    #[Override]
    public function description(): string
    {
        return 'Create the domains and routes of an OpenAPI document: orbel make:api openapi.json';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $file = $arguments->first() ?? 'openapi.json';
        $path = str_starts_with($file, '/') ? $file : $this->basePath . '/' . $file;
        $resources = ApiDocument::read($path, $file)->resources();
        $result = array_reduce($resources, $this->generate(...), ['created' => [], 'skipped' => []]);
        $output->result($arguments, $result, self::summary($result));

        return 0;
    }

    /**
     * Writes the domain and the routes of a resource, unless its domain is already there.
     *
     * @param array{created: list<string>, skipped: list<string>} $result
     * @param ApiResource $resource
     *
     * @return array{created: list<string>, skipped: list<string>}
     */
    private function generate(array $result, array $resource): array
    {
        $name = $resource['name'];

        if (is_dir(sprintf('%s/src/%s', $this->basePath, Plural::of($name)))) {
            $result['skipped'][] = $name;

            return $result;
        }

        $domain = new DomainFiles($this->basePath, $resource['actions']);
        $domain->write($name, $resource['rules'], $resource['path'], $resource['version']);
        $result['created'][] = $name;

        return $result;
    }

    /**
     * @param array{created: list<string>, skipped: list<string>} $result
     */
    private static function summary(array $result): string
    {
        $text = sprintf('Created: %s', $result['created'] === [] ? 'nothing' : implode(', ', $result['created']));

        $skipped = implode(', ', $result['skipped']);

        return $text . ($skipped === '' ? '' : sprintf(' (already there: %s)', $skipped));
    }
}
