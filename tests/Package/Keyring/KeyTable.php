<?php

declare(strict_types=1);

namespace Orbel\Tests\Package\Keyring;

use Orbel\Persistence\Migration\RequiredTable;
use Override;

final readonly class KeyTable implements RequiredTable
{
    #[Override]
    public function file(): string
    {
        return __DIR__ . '/stubs/create_door_keys.sql';
    }

    #[Override]
    public function advice(): string
    {
        return 'The table of the keys is not in migrations/. Run: orbel add keyring (K18)';
    }
}
