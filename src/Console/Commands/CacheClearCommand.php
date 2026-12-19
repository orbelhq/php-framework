<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Cache\Cache;
use Orbel\Config\Env;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;

final readonly class CacheClearCommand implements Command
{
    public function __construct(private string $basePath) {}

    public function name(): string
    {
        return 'cache:clear';
    }

    public function description(): string
    {
        return 'Delete every entry of the cache (storage/cache)';
    }

    public function run(Arguments $arguments, Output $output): int
    {
        $storage = Env::load($this->basePath . '/.env')->get('ORBEL_STORAGE_PATH', $this->basePath . '/storage');
        (new Cache($storage . '/cache'))->clear();
        $arguments->json() ? $output->json(['cleared' => true]) : $output->line('Cache cleared.');

        return 0;
    }
}
