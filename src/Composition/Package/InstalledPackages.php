<?php

declare(strict_types=1);

namespace Orbel\Composition\Package;

use Composer\InstalledVersions;
use LogicException;

/** @internal */
final class InstalledPackages
{
    private const string TYPE = 'orbel-package';

    /** Only the packages of Orbel attach to the core: it could not promise the protections of the others (K8). */
    private const string VENDOR = 'orbel/';

    /** @return list<class-string<Package>> */
    public static function classes(): array
    {
        $names = array_filter(
            array_unique(InstalledVersions::getInstalledPackagesByType(self::TYPE)),
            static fn(string $name): bool => str_starts_with($name, self::VENDOR),
        );

        return array_map(self::classOf(...), array_values($names));
    }

    /** @return class-string<Package> the one that its `composer.json` names in `extra.orbel` */
    private static function classOf(string $name): string
    {
        $manifest = file_get_contents(InstalledVersions::getInstallPath($name) . '/composer.json');
        $content = json_decode((string) $manifest, associative: true);
        $extra = is_array($content) ? $content['extra'] ?? null : null;
        $class = is_array($extra) ? $extra['orbel'] ?? null : null;

        return is_string($class) && is_subclass_of($class, Package::class)
            ? $class
            : throw new LogicException(
                "The package {$name} does not name the class that starts it. Install it again (K8).",
            );
    }
}
