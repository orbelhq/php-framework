<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Closure;
use Orbel\Console\NewResource;
use Orbel\Console\Property;
use Orbel\Console\PropertySchema;
use Orbel\Console\ResourceFiles;
use Orbel\Console\ResourceNames;
use Orbel\Database\Dialect;
use Orbel\Filesystem\Folders;

/**
 * What the generator writes for the longest names that it takes, 24 characters of one word or of many, with 30 fields
 * of 40 characters: the rules of `orbel check` find nothing.
 */
final class GeneratedProject
{
    private const array NAMES = ['Internationalshippinglab', 'AbCbDbEbFbGbHbIb', 'Category'];

    private const array SCHEMA = ['type' => 'string', 'minLength' => 1, 'maxLength' => 80]
        + ['enum' => ['first_value', 'second_value', 'third_value']];

    private const string ROUTES = "<?php\n\ndeclare(strict_types=1);\n\nuse Orbel\\Foundation\\Application;\n\n"
        . "return static fn(Application \$app): Application => \$app\n    ->version(1);\n";

    /**
     * Writes the project in a temporary folder, gives the path of each of its files to the check, then removes it.
     *
     * @param Closure(list<string>): void $check
     */
    public static function check(Closure $check): void
    {
        $path = sys_get_temp_dir() . '/orbel-generated-' . bin2hex(random_bytes(4));

        try {
            self::write($path);
            $files = array_filter(Folders::files($path), static fn(string $file): bool => str_ends_with($file, 'php'));
            $check(array_values(array_map(static fn(string $file): string => $path . '/' . $file, $files)));
        } finally {
            Folders::remove($path);
        }
    }

    private static function write(string $path): void
    {
        mkdir($path . '/bootstrap', recursive: true);
        file_put_contents($path . '/bootstrap/routes.php', self::ROUTES);
        $files = new ResourceFiles($path, Dialect::Sqlite);

        foreach (self::NAMES as $name) {
            $files->write(NewResource::of(ResourceNames::of($name), self::properties(), 1));
        }
    }

    /**
     * @return list<Property>
     */
    private static function properties(): array
    {
        return array_map(
            static fn(int $number): Property => new Property(
                sprintf('%s_%02d', str_repeat('international', 2) . 'fieldnames', $number),
                new PropertySchema(self::SCHEMA),
            ),
            range(1, 30),
        );
    }
}
