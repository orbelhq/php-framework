<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Orbel\Http\Resource;
use Override;

/**
 * A resource that lists the fields of a lamp, and lets a test list others.
 *
 * @extends Resource<Lamp>
 */
final class LampFieldsResource extends Resource
{
    private const array FIELDS = ['name', 'id'];

    #[Override]
    public function toArray(): array
    {
        return $this->only(self::FIELDS);
    }

    /**
     * @param list<string> $fields
     *
     * @return array<string, mixed>
     */
    public function listed(array $fields): array
    {
        return $this->only($fields);
    }
}
