<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\ApiRoutes;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\NewResource;
use Orbel\Console\Output;
use Orbel\Console\Property;
use Orbel\Console\ResourceFiles;
use Orbel\Console\ResourceNames;
use Orbel\Console\UsageException;
use Orbel\Database\Database;
use Orbel\Foundation\Application;
use Override;
use RuntimeException;

/**
 * `orbel make resource`: writes the domain of a resource, with its table and its test, and lists it in the last
 * version of the API.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeResourceCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'make resource';
    }

    #[Override]
    public function description(): string
    {
        return 'Create a domain, its table and its test: orbel make resource Product name:string price:number';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $resource = $this->asked($arguments);
        $dialect = Application::open($this->basePath)->container->make(Database::class)->dialect();
        $files = new ResourceFiles($this->basePath, $dialect);
        $present = $files->present($resource->names);

        if ($present !== null) {
            throw new RuntimeException(sprintf('%s exists already: nothing was written.', $present));
        }

        $written = $files->write($resource);
        $output->files($arguments, $written, 'Create its table with orbel migrate, then run orbel check.');

        return 0;
    }

    /**
     * @throws UsageException when the line names no resource that can be written
     */
    private function asked(Arguments $arguments): NewResource
    {
        try {
            $names = ResourceNames::of($arguments->first() ?? '');
            $properties = array_map(Property::parse(...), array_slice($arguments->positional, 1));
            $version = max(1, new ApiRoutes($this->basePath)->lastVersion());

            return NewResource::of($names, $properties, $version);
        } catch (InvalidArgumentException $error) {
            throw new UsageException($error->getMessage(), previous: $error);
        }
    }
}
