<?php

declare(strict_types=1);

namespace Orbel\Composition\Package;

use Orbel\Persistence\Migration\RequiredTable;
use Orbel\Persistence\OldRows;
use Override;

/** @internal */
final readonly class PackageTable implements RequiredTable
{
    /**
     * @param string $file the stub that creates it
     * @param string $command what writes this stub in the project, such as `orbel add auth`
     * @param ?OldRows $oldRows null when nothing grows old in this table
     */
    public function __construct(private string $file, private string $command, public ?OldRows $oldRows = null) {}

    #[Override]
    public function file(): string
    {
        return $this->file;
    }

    #[Override]
    public function advice(): string
    {
        return 'This project needs the table of ' . basename($this->file) . ', which is not in migrations/. '
            . "Run: {$this->command} (K18)";
    }
}
