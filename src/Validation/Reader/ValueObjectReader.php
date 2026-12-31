<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use Orbel\Decimal\Decimal;
use Orbel\Decimal\InvalidDecimal;
use Orbel\Domain\Error\Invalid;
use Orbel\Domain\Identifier;
use Orbel\Domain\ValueObject;
use Orbel\Validation\ErrorCode;
use Orbel\Validation\Field;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use Override;
use ReflectionClass;

/** @internal */
final readonly class ValueObjectReader implements ValueReader
{
    /** @param ReflectionClass<covariant Identifier|Decimal|ValueObject> $class */
    public function __construct(private ReflectionClass $class, private Field $inside) {}

    #[Override]
    public function read(mixed $sent, FieldPath $path): Identifier|Decimal|ValueObject|null
    {
        $inside = $this->inside->value->read($sent, $path);

        if ($path->isRefused()) {
            return null;
        }

        try {
            return $this->class->newInstance($inside);
        } catch (Invalid|InvalidDecimal $refusal) {
            $path->refuse(ErrorCode::of($refusal), $refusal->getMessage());

            return null;
        }
    }

    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        return match (true) {
            $this->class->getName() === Decimal::class => new Schema(['type' => 'string', 'format' => 'decimal']),
            $this->class->isSubclassOf(Identifier::class) => new Schema(['type' => 'string', 'format' => 'uuid']),
            // Its own default is for the code of the project: the caller always sends the value.
            default => $this->inside->schema($named)->without('default'),
        };
    }
}
