<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Http\Resource;
use Override;

/**
 * Named after its model and without a plain `@extends` tag: the schema finds `Thing` by the name.
 *
 * @phpstan-extends Resource<Thing>
 */
final class ThingResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        $model = $this->model;

        return ['kind' => $model instanceof Thing ? $model->kind : 'unknown', 'gone' => null];
    }
}
