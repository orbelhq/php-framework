<?php

declare(strict_types=1);

namespace Orbel\Persistence\Migration;

/**
 * Encrypts again with the new key what an old one encrypted, each time that `migrate` runs (J44).
 *
 * @internal
 */
interface Renewal
{
    /** Refuses when no key decrypts one of them: the old key must not go yet. */
    public function run(): void;
}
