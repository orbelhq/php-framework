<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Http\Resource;
use Override;

/**
 * @extends Resource<Part>
 */
final class PartResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        return ['gadget' => $this->model->gadget->id];
    }
}
