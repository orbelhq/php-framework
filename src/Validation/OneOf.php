<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;

#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final readonly class OneOf
{
    /** @var list<string> */
    public array $texts;

    public function __construct(string ...$texts)
    {
        $this->texts = array_values($texts);
    }
}
