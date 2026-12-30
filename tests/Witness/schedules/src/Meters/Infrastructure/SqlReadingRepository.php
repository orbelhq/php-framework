<?php

declare(strict_types=1);

namespace Energy\Meters\Infrastructure;

use Energy\Meters\Domain\Reading;
use Energy\Meters\Domain\ReadingRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlReadingRepository implements ReadingRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(Reading $reading): void
    {
        $this->database->save('readings', $reading);
    }
}
