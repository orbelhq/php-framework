<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\ApiDocument;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\NewResource;
use Orbel\Console\Output;
use Orbel\Console\ResourceFiles;
use Orbel\Database\Database;
use Orbel\Foundation\Application;
use Override;

/**
 * `orbel make api`: writes a domain for each `POST /v1/products` of an OpenAPI document. A domain that exists is left
 * as it is; one that the code cannot follow is not written, with its reason.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeApiCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'make api';
    }

    #[Override]
    public function description(): string
    {
        return 'Create the domains of an OpenAPI document: orbel make api openapi.json';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $file = $arguments->first() ?? 'openapi.json';
        $document = ApiDocument::read(str_starts_with($file, '/') ? $file : $this->basePath . '/' . $file);
        $dialect = Application::open($this->basePath)->container->make(Database::class)->dialect();
        $files = new ResourceFiles($this->basePath, $dialect);
        $done = ['files' => [], 'skipped' => [], 'refused' => []];

        foreach ($document->resources() as $path => $resource) {
            [$kind, $lines] = self::make($files, $path, $resource);
            $done[$kind] = [...$done[$kind], ...$lines];
        }

        $output->result($arguments, $done, self::summary($done));

        return $done['refused'] === [] ? 0 : 1;
    }

    /**
     * What happened to the resource of a path, with its files or its reason.
     *
     * @return array{'files'|'skipped'|'refused', list<string>}
     */
    private static function make(ResourceFiles $files, string $path, NewResource|string $resource): array
    {
        if (is_string($resource)) {
            return ['refused', [$path . ': ' . $resource]];
        }

        $present = $files->present($resource->names);

        return $present === null ? ['files', $files->write($resource)] : ['skipped', [$present]];
    }

    /**
     * @param array{files: list<string>, skipped: list<string>, refused: list<string>} $done
     */
    private static function summary(array $done): string
    {
        $lines = [
            ...array_map(static fn(string $file): string => 'Written: ' . $file, array_unique($done['files'])),
            ...array_map(static fn(string $path): string => 'Already there: ' . $path, $done['skipped']),
            ...array_map(static fn(string $reason): string => 'Not written: ' . $reason, $done['refused']),
            ...($done['files'] === [] ? [] : ['Create the tables with orbel migrate, then run orbel check.']),
        ];

        return $lines === [] ? 'No POST /v1/products in the document.' : implode(PHP_EOL, $lines);
    }
}
