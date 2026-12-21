<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\Resource;
use Override;

/**
 * A resource whose `id` is a decimal number, which names no path.
 *
 * @extends Resource<object>
 */
final class DecimalIdResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        return ['id' => 1.5];
    }
}
