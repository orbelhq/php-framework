<?php

declare(strict_types=1);

namespace Orbel\Persistence\Migration;

/**
 * A table that a project must hold in its `migrations/` (K18).
 *
 * @internal
 */
interface RequiredTable
{
    /** @return string the stub that creates it, such as `…/create_api_keys.sql` */
    public function file(): string;

    /** @return string what a developer reads when the project does not hold it */
    public function advice(): string;
}
