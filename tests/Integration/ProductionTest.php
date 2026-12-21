<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\TestCase;

final class ProductionTest extends TestCase
{
    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-production-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/config', 0o777, true);
        mkdir($this->project . '/routes');
        file_put_contents(
            $this->project . '/config/app.php',
            ProjectFile::config("['env' => \$env->get('APP_ENV', 'production'), 'debug' => \$env->bool('APP_DEBUG')]"),
        );
        file_put_contents(
            $this->project . '/routes/v1.php',
            ProjectFile::routes("\$router->get('/boom', static fn(): never => throw new RuntimeException('secret'));"),
        );
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testDebugShowsTheErrorOutsideProduction(): void
    {
        file_put_contents($this->project . '/.env', "APP_ENV=local\nAPP_DEBUG=true\nLOG_LEVEL=critical\n");

        self::assertSame('secret', $this->boom()['detail'] ?? null);
    }

    public function testDebugIsIgnoredInProduction(): void
    {
        file_put_contents($this->project . '/.env', "APP_ENV=production\nAPP_DEBUG=true\nLOG_LEVEL=critical\n");
        $body = $this->boom();

        self::assertArrayNotHasKey('detail', $body);
        self::assertArrayNotHasKey('trace', $body);
    }

    /**
     * @return array<mixed>
     */
    private function boom(): array
    {
        $response = new TestClient(Application::create($this->project))->get('/v1/boom');
        self::assertSame(500, $response->status());

        return $response->json();
    }
}
