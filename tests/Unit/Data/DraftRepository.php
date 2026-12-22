<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Repository;

/**
 * @extends Repository<Draft>
 */
final class DraftRepository extends Repository
{
    protected string $model = Draft::class;
}
