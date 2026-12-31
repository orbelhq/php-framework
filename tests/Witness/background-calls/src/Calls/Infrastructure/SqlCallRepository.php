<?php

declare(strict_types=1);

namespace Errands\Calls\Infrastructure;

use Errands\Calls\Domain\Call;
use Errands\Calls\Domain\CallRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlCallRepository implements CallRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(Call $call): void
    {
        $this->database->save('calls', $call);
    }
}
