<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Filesystem\Files;
use PHPUnit\Framework\Assert;

/**
 * A class that a test writes in a file of its own and loads, for code that the style of the code would rewrite, or
 * that PHPStan would refuse, such as a keyword in upper case or a method without its docblock.
 */
final class WrittenClass
{
    /**
     * @param string $header the lines before the class: its namespace and its imports
     * @param string $declaration the class from its name on, `{name}` standing for that name
     *
     * @return class-string the name of the class, with its namespace
     */
    public static function load(string $folder, string $header, string $declaration = '{name} {}'): string
    {
        $name = 'Written' . bin2hex(random_bytes(4));
        $file = $folder . '/' . $name . '.php';
        Files::write($file, "<?php\n" . $header . 'final class ' . str_replace('{name}', $name, $declaration) . "\n");
        require $file;
        $named = static fn(string $class): bool => preg_match('/(?:^|\\\\)' . $name . '\z/', $class) === 1;
        $class = array_find(get_declared_classes(), $named);
        Assert::assertNotNull($class);

        return $class;
    }
}
