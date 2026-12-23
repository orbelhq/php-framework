<?php

declare(strict_types=1);

namespace Orbel\Tests\Contracts;

use Orbel\Data\Model;
use Orbel\Data\Unique;

/**
 * A model whose domain gives its id, such as a UUID or a ULID.
 */
#[Model]
final readonly class Ticket
{
    public string $id;

    #[Unique]
    public string $code;

    public int $version;
}
