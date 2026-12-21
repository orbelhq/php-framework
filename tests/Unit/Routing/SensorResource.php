<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Http\Resource;
use Override;

/**
 * Named after its model and without a plain `@extends` tag: the schema finds `Sensor` by the name.
 *
 * @phpstan-extends Resource<Sensor>
 */
final class SensorResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        $model = $this->model;

        return ['kind' => $model instanceof Sensor ? $model->kind : 'unknown', 'gone' => null];
    }
}
