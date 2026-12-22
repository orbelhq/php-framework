<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\ApiDocument;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\DomainFiles;
use Orbel\Console\Output;
use Orbel\Console\TerminalJson;
use Orbel\Data\Plural;
use Override;
use RuntimeException;

/**
 * Design first: turns the resources of an OpenAPI document into domains and routes. Each `POST /v1/products`
 * with a JSON body that has properties becomes `src/Products/`, a module with its façade and its four layers, and
 * its routes in `routes/v1/products.php`, with the rules of the body: the routes of the operations that the
 * document declares on `/v1/products` and `/v1/products/{id}`. An existing domain is left as it is, and its
 * operations are listed with the others that were not written.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 *
 * @phpstan-import-type ApiResource from ApiDocument
 */
final readonly class MakeApiCommand implements Command
{
    /** What make:api writes, said when the document has other operations. */
    private const string WRITES = 'make:api writes GET and POST of /v{n}/{plural} and GET, PATCH and DELETE of '
        . '/v{n}/{plural}/{id}, where the POST takes a JSON object with properties.';

    private const string NEXT = 'The rules come from the POST body; summaries, query parameters, responses, keywords '
        . 'beside a $ref, array item types and nested properties are not read. Run orbel check, add the tests of the '
        . 'routes, and a migration of each table for STORAGE_DRIVER=database.';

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
        $document = ApiDocument::read($path, $file);
        $resources = $this->writable($document->resources());
        $done = array_reduce($resources, $this->generate(...), ['created' => [], 'skipped' => [], 'written' => []]);
        $result = [
            'created' => $done['created'],
            'skipped' => $done['skipped'],
            'ignored' => $document->ignored($done['written']),
            'next' => self::next($done['created']),
        ];
        $output->result($arguments, $result, self::summary($result));

        return 0;
    }

    /**
     * The resources, once none whose domain is new has its routes file already: otherwise make:api would stop after
     * writing the domains before it.
     *
     * @param list<ApiResource> $resources
     *
     * @return list<ApiResource>
     *
     * @throws RuntimeException naming the first routes file there already, before any file is written
     */
    private function writable(array $resources): array
    {
        $taken = array_find($resources, $this->isTaken(...));

        return $taken === null
            ? $resources
            : throw new RuntimeException(sprintf('%s already exists.', self::routesFile($taken)));
    }

    /**
     * Whether the routes file of a resource whose domain is new is there already.
     *
     * @param ApiResource $resource
     */
    private function isTaken(array $resource): bool
    {
        return !$this->hasDomain($resource['name']) && is_file($this->basePath . '/' . self::routesFile($resource));
    }

    private function hasDomain(string $name): bool
    {
        return is_dir(sprintf('%s/src/%s', $this->basePath, Plural::of($name)));
    }

    /**
     * @param ApiResource $resource
     */
    private static function routesFile(array $resource): string
    {
        return DomainFiles::routesFile($resource['name'], $resource['version']);
    }

    /**
     * Writes the domain and the routes of a resource, unless its domain is already there.
     *
     * @param array{created: list<string>, skipped: list<string>, written: list<string>} $result the domains
     *     created, those already there, and the operations written
     * @param ApiResource $resource
     *
     * @return array{created: list<string>, skipped: list<string>, written: list<string>}
     */
    private function generate(array $result, array $resource): array
    {
        $name = $resource['name'];

        if ($this->hasDomain($name)) {
            $result['skipped'][] = $name;

            return $result;
        }

        $domain = new DomainFiles($this->basePath, $resource['actions']);
        $domain->write($name, $resource['rules'], $resource['path'], $resource['version']);

        return [
            'created' => [...$result['created'], $name],
            'skipped' => $result['skipped'],
            'written' => [...$result['written'], ...$resource['operations']],
        ];
    }

    /**
     * The domains created and those already there, the operations not written and what to do next.
     *
     * @param array{created: list<string>, skipped: list<string>, ignored: list<string>, next: ?string} $result
     */
    private static function summary(array $result): string
    {
        $text = sprintf('Created: %s', $result['created'] === [] ? 'nothing' : implode(', ', $result['created']));
        $skipped = implode(', ', $result['skipped']);
        $first = $text . ($skipped === '' ? '' : sprintf(' (already there: %s)', $skipped));

        return implode(PHP_EOL, [$first, ...self::ignoredLines($result['ignored']), ...self::nextLine($result)]);
    }

    /**
     * @param list<string> $ignored
     *
     * @return list<string>
     */
    private static function ignoredLines(array $ignored): array
    {
        $quoted = implode(', ', array_map(TerminalJson::encode(...), $ignored));

        return $ignored === [] ? [] : ['Not written: ' . $quoted, self::WRITES];
    }

    /**
     * What to do after the domains that were created; null when none was.
     *
     * @param list<string> $created
     */
    private static function next(array $created): ?string
    {
        return $created === [] ? null : self::NEXT;
    }

    /**
     * @param array{next: ?string} $result
     *
     * @return list<string>
     */
    private static function nextLine(array $result): array
    {
        return $result['next'] === null ? [] : [$result['next']];
    }
}
