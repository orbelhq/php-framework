<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\NumberedFiles;
use Orbel\Console\Output;
use Orbel\Console\ProjectFiles;
use Override;

/**
 * `orbel make seed`: the next numbered file of `database/seeds`, which adds no row until it is written.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeSeedCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'make seed';
    }

    #[Override]
    public function description(): string
    {
        return 'Create the next file of database/seeds: orders';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $name = NumberedFiles::nameFrom($arguments, 'orbel make seed orders');
        $file = NumberedFiles::Seeds->next($this->basePath, $name);
        $seed = ProjectFiles::render('seed', ['{{name}}' => $name]);
        $next = 'Write its rows, then run orbel db seed.';
        $output->files($arguments, ProjectFiles::create($this->basePath, [$file => $seed]), $next);

        return 0;
    }
}
