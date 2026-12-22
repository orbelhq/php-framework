<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Orbel\Http\Resource;
use Override;

/**
 * @extends Resource<Shade>
 */
final class ShadeResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        return ['color' => $this->color, 'code' => $this->model->code()];
    }
}
