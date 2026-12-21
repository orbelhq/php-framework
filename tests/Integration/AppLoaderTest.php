<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Filesystem\Folders;
use Orbel\Foundation\AppLoader;
use Orbel\Testing\TestClient;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AppLoaderTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-loader-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/bootstrap', recursive: true);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testTheApplicationOfBootstrapIsUsed(): void
    {
        file_put_contents($this->project . '/bootstrap/app.php', <<<'PHP'
            <?php
            $app = Orbel\Foundation\Application::create(dirname(__DIR__));
            $app->routes(static fn(Orbel\Routing\Router $router) => $router->get('/booted', static fn(): array => []));

            return $app;
            PHP);

        self::assertSame(200, new TestClient(new AppLoader($this->project)->load())->get('/booted')->status());
    }

    public function testABootstrapThatReturnsSomethingElseIsRefused(): void
    {
        file_put_contents($this->project . '/bootstrap/app.php', "<?php return 'not an application';");

        $this->expectExceptionObject(
            new RuntimeException('bootstrap/app.php must return an Orbel\Foundation\Application.'),
        );
        new AppLoader($this->project)->load();
    }
}
