<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Http\Resource;
use Override;

/**
 * @extends Resource<Diary>
 */
final class DiaryResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        return ['mood' => $this->model->mood->value];
    }
}
