<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Error;
use Orbel\Http\Resource;
use Override;

/**
 * A resource with a bug: the schema does not hide it.
 *
 * @extends Resource<Memo>
 */
final class BrokenResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        throw new Error('A bug of the application.');
    }
}
