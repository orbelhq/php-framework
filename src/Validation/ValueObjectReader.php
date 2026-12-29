<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Orbel\Domain\Error\Invalid;
use Orbel\Domain\Identifier;
use Orbel\Domain\ValueObject;
use Orbel\Number\InvalidNumber;
use Orbel\Number\Number;
use Override;
use ReflectionClass;

/** @internal */
final readonly class ValueObjectReader implements ValueReader
{
    /** @param ReflectionClass<covariant Identifier|Number|ValueObject> $class */
    public function __construct(private ReflectionClass $class, private ValueReader $inside = new TextReader()) {}

    #[Override]
    public function read(mixed $sent, FieldPath $path): Identifier|Number|ValueObject|null
    {
        $inside = $this->inside->read($sent, $path);

        if ($path->isRefused()) {
            return null;
        }

        try {
            return $this->class->newInstance($inside);
        } catch (Invalid|InvalidNumber $refusal) {
            $path->refuse(ErrorCode::of($refusal), $refusal->getMessage());

            return null;
        }
    }
}
