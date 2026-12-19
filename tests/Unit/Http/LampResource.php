<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Orbel\Http\Resource;

/**
 * @extends Resource<Lamp>
 */
final class LampResource extends Resource
{
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => strtoupper($this->name), 'same' => $this->model->name === $this->name];
    }
}
