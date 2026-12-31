<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package;

use Composer\Autoload\ClassLoader;

/** Installs a package in the way of Composer, which looks in the folder of each autoloader. */
final class InstalledPackage
{
    /** @param string $folder the one of its `composer.json` */
    public static function in(string $name, string $folder): void
    {
        $vendor = sys_get_temp_dir() . '/vendor-' . bin2hex(random_bytes(6));
        mkdir("{$vendor}/composer", recursive: true);
        $versions = [$name => ['type' => 'orbel-package', 'install_path' => $folder, 'dev_requirement' => false]];
        $installed = var_export(['root' => ['name' => 'shop/api'], 'versions' => $versions], true);
        file_put_contents("{$vendor}/composer/installed.php", "<?php return {$installed};");

        new ClassLoader($vendor)->register();
    }
}
