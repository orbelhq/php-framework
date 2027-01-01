<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Observability\Metrics\Steps;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class ProjectRequestsTest extends TestCase
{
    public function testShowsTheDocumentationOfAnOpenProject(): void
    {
        $answer = self::documentation([
            'OPENAPI' => 'public',
            'SERVICE_NAME' => 'post',
            'SERVICE_VERSION' => '1.4.0',
            'IDEMPOTENCY_STORE' => 'database',
        ]);

        self::assertSame(200, $answer->status);
        self::assertStringContainsString('"title":"post","version":"1.4.0"', $answer->content);
        self::assertStringContainsString('Too Many Requests: 600 per minute per caller', $answer->content);
        self::assertStringContainsString('"name":"Idempotency-Key"', $answer->content);
        self::assertStringContainsString('"operationId":"parcelsGetParcel"', $answer->content);
    }

    public function testNamesNoKeyThatTheProjectRefuses(): void
    {
        $answer = self::documentation(['OPENAPI' => 'public']);

        self::assertSame(200, $answer->status);
        self::assertStringNotContainsString('Idempotency-Key', $answer->content);
    }

    public function testAnswersAsForAnUnknownAddressWhenItIsClosed(): void
    {
        $answer = self::documentation([]);

        self::assertSame(404, $answer->status);
        self::assertStringContainsString('"code":"route_not_found"', $answer->content);
    }

    public function testOpensAnAddressToThoseThatAGuardOfTheProjectAllows(): void
    {
        $site = new WitnessSite('', TestDatabase::empty('sqlite:'));

        $said = $site->command('feature', 'preview', 'OfficeOnly');

        self::assertStringStartsWith('preview: OfficeOnly since', $said[0] ?? '');
        self::assertSame(200, $site->call('GET /v1/previews')->status);
    }

    public function testSaysWhatToDoFirstInANewProject(): void
    {
        $answer = self::answer('/Witness/empty', ['ENVIRONMENT' => 'local'], '/');

        self::assertSame(404, $answer->status);
        self::assertStringContainsString('"code":"route_not_found"', $answer->content);
        self::assertStringContainsString('orbel make domain Invoice', $answer->content);
    }

    #[TestWith(['/Witness/empty', 'production', '/'], 'on a server')]
    #[TestWith(['/Witness/empty', 'local', '/v1/invoices'], 'at another address')]
    #[TestWith(['/Witness', 'local', '/'], 'when the project has a route')]
    public function testSaysNothingMoreOfAnUnknownAddress(string $folder, string $environment, string $path): void
    {
        $answer = self::answer($folder, ['ENVIRONMENT' => $environment], $path);

        self::assertStringContainsString('"detail":"No route matches."', $answer->content);
    }

    /** @param array<string, string> $settings */
    private static function documentation(array $settings): OutgoingResponse
    {
        return self::answer('/Witness', $settings, '/openapi.json');
    }

    /** @param array<string, string> $settings */
    private static function answer(string $folder, array $settings, string $path): OutgoingResponse
    {
        $settings += ['DATABASE_URL' => TestDatabase::empty('sqlite:')->address, 'TRUSTED_PROXIES' => 'none'];
        $project = new ProjectFolder(dirname(__DIR__) . $folder);

        return new CompositionRoot(new CoreSettings($settings), $project)
            ->app(Steps::ofAStart())
            ->handle(new Request('GET', $path, [], IncomingBody::of('')), Steps::ofARequest());
    }
}
