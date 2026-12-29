<?php

declare(strict_types=1);

namespace Orbel\Validation;

/** @internal */
final readonly class Field
{
    /** @param string $property where the value goes: the caller can know it under another name, such as `X-Shop` */
    public function __construct(public string $property, public ValueReader $value, public bool $isRequired) {}
}
