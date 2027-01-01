<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Tools;

use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\App;
use Orbel\Observability\Metrics\Steps;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Tests\Composition\Package\InstalledPackage;
use Orbel\Tests\NewProject;
use Orbel\Tests\Persistence\TestDatabase;

/** A project whose tools the package of `Toolbox` shows and calls. */
final class ToolSite
{
    private const string FILE = 'src/Shop/EntryPoints/ShopRoutes.php';

    private const string CLASSES = <<<'PHP'
        <?php
        use Orbel\Application\Caller;
        use Orbel\Http\Server\{Callers, IncomingRequest};
        use Orbel\Security\Guard;
        final class Look
        {
            public function run(Caller $caller): void {}
        }
        final class Visit
        {
            public function run(Caller $caller, string $place): void {}
        }
        class Badges implements Callers
        {
            public function findUserId(IncomingRequest $request): ?string
            {
                $badge = $request->header('Authorization');
                return str_starts_with($badge, static::class) ? substr($badge, strlen(static::class) + 1) : null;
            }
        }
        final class Robots extends Badges {}
        final class Broken implements Callers
        {
            public function findUserId(IncomingRequest $request): never
            {
                throw new RuntimeException('The badges are not readable.');
            }
        }
        final class ChiefOnly implements Guard
        {
            public function allows(Caller $caller): bool
            {
                return $caller->id === 'chief';
            }
        }

        PHP;

    public static function tools(App $app, string $authorization = ''): OutgoingResponse
    {
        return self::send($app, '/tools', $authorization);
    }

    public static function used(App $app, string $tool, string $authorization): OutgoingResponse
    {
        return self::answer($app, '/use', ['authorization' => $authorization, 'x-tool' => $tool]);
    }

    public static function call(App $app, string $address, string $tool): OutgoingResponse
    {
        return self::answer($app, "/call{$address}", ['authorization' => 'Badges ann', 'x-tool' => $tool]);
    }

    public static function send(App $app, string $address, string $authorization = ''): OutgoingResponse
    {
        return self::answer($app, $address, ['authorization' => $authorization]);
    }

    /** @param array<string, string> $headers */
    public static function answer(App $app, string $address, array $headers): OutgoingResponse
    {
        return $app->handle(new Request('GET', $address, $headers, IncomingBody::of('')), Steps::ofARequest());
    }

    /**
     * @param array<string, string> $settings
     * @param array<string, string> $files the other ones of the project, by name
     */
    public static function app(string $routes, array $settings = [], array $files = []): App
    {
        InstalledPackage::in('orbel/toolbox', dirname(__DIR__, 3) . '/Composition/Package/Toolbox');
        $start = "<?php\nuse Orbel\\Routing\\Route;\nrequire_once dirname(__DIR__, 3) . '/classes.php';\n";
        $folder = NewProject::with(self::FILE, $start . $routes);

        foreach (['classes.php' => self::CLASSES, ...$files] as $name => $content) {
            file_put_contents("{$folder}/{$name}", $content);
        }

        copy(TableModel::FeatureFlags->file(), "{$folder}/migrations/20261231_000000_create_feature_flags.sql");
        $settings += [
            'DATABASE_URL' => TestDatabase::empty('sqlite:')->address,
            'ENVIRONMENT' => 'production',
            'TRUSTED_PROXIES' => 'none',
        ];

        $project = new ProjectFolder($folder);
        $local = new CoreSettings(['ENVIRONMENT' => 'local'] + $settings);
        new CompositionRoot($local, $project)->commands->migrate($local)->run([], static function (): void {});

        return new CompositionRoot(new CoreSettings($settings), $project)->app(Steps::ofAStart());
    }
}
