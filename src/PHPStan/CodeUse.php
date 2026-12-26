<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

/**
 * A class or a function that some code uses, on a line.
 */
final readonly class CodeUse
{
    /**
     * @param string $name that of a class, or that of a function followed by `()`
     * @param bool $isStorage whether it reaches a database, by itself or by what it extends
     * @param bool $isHeld whether the code has a value of the class there, rather than its name
     * @param bool $isCalled whether the code uses a method or a property of that value
     */
    public function __construct(
        public string $name,
        public int $line,
        public bool $isStorage = false,
        public bool $isHeld = false,
        public bool $isCalled = false,
    ) {}
}
