<?php

declare(strict_types=1);

namespace Orbel\Tests\Contracts;

use Orbel\Data\Model;

/**
 * A model that names a note by its id.
 */
#[Model]
final readonly class NoteLink
{
    public int $id;

    public int $note_id;
}
