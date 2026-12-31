<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Discovery\ProjectFolder;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Observability\Metrics\Steps;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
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

    /** @param array<string, string> $settings */
    private static function documentation(array $settings): OutgoingResponse
    {
        $settings += ['DATABASE_URL' => TestDatabase::empty('sqlite:')->address, 'TRUSTED_PROXIES' => 'none'];
        $project = new ProjectFolder(dirname(__DIR__) . '/Witness');

        return new CompositionRoot(new CoreSettings($settings), $project)
            ->app(Steps::ofAStart())
            ->handle(new Request('GET', '/openapi.json', [], IncomingBody::of('')), Steps::ofARequest());
    }
}
