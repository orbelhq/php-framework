<?php

declare(strict_types=1);

namespace Orbel\Http;

/**
 * The JSON shape of a resource. Keys are snake_case.
 */
interface JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
