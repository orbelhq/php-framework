<?php

declare(strict_types=1);

namespace Orbel\Domain;

/** A value without an identity: two with the same fields are the same, such as two amounts of 5 euros. */
abstract readonly class ValueObject {}
