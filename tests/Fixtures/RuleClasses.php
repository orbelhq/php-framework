<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Filesystem\Folders;

/**
 * Loads the rules before PHPStan reads a class that it does not know: it then replaces how PHP opens a file, and
 * Infection could no longer put a mutant in place of a rule that is loaded later.
 */
final class RuleClasses
{
    public static function load(): void
    {
        foreach (Folders::files(dirname(__DIR__, 2) . '/src/PHPStan') as $file) {
            class_exists('Orbel\PHPStan\\' . basename($file, '.php'));
        }
    }
}
