<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[TestWith(['local'])]
    #[TestWith(['development'])]
    #[TestWith(['testing'])]
    public function testDebugShowsTheErrorInDevelopment(string $environment): void
    {
        $this->env("APP_ENV={$environment}\nAPP_DEBUG=true\n");

        self::assertSame('secret', $this->boom()['detail'] ?? null);
    }

    #[TestWith(['production'])]
    #[TestWith(['staging'])]
    #[TestWith(['Local'])]
    #[TestWith([''])]
    public function testDebugIsIgnoredAnywhereElse(string $environment): void
    {
        $this->env("APP_ENV={$environment}\nAPP_DEBUG=true\n");
        $body = $this->boom();

        self::assertArrayNotHasKey('detail', $body);
        self::assertArrayNotHasKey('trace', $body);
    }

    public function testAppHostsNamesTheHostsOfTheApi(): void
    {
        $this->env("APP_HOSTS=api.example.com, 192.0.2.1\n");
        $client = new TestClient(Application::create($this->project));

        self::assertSame(404, $client->get('/v1/none', ['Host' => '192.0.2.1:8000'])->status());
        self::assertSame(421, $client->get('/v1/none', ['Host' => 'evil.example'])->status());
    }

    public function testAWrongHostStopsTheStart(): void
    {
        $this->env("APP_HOSTS=*.example.com\n");
        $this->expectExceptionMessage('APP_HOSTS must be a host name or an IP address, not "*.example.com".');

        Application::create($this->project);
    }

    private function env(string $settings): void
    {
        file_put_contents($this->project . '/.env', $settings . "LOG_LEVEL=critical\n");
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
