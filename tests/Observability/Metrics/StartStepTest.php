<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Metrics;

use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Observability\Metrics\StartStep;
use Orbel\Observability\Metrics\Steps;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class StartStepTest extends TestCase
{
    public function testFollowEachOther(): void
    {
        self::assertSame(['logs', 'discovery', 'assembly', 'checks'], self::steps(''));
    }

    #[TestDox('Stop at $last when the start says "$sentence"')]
    #[TestWith(['missing', 'implements Missing', 'assembly'])]
    #[TestWith(['static-variable', 'keep $total from one request', 'assembly'])]
    #[TestWith(['closed-route', 'for a signed in user', 'discovery'])]
    #[TestWith(['unlimited-sign-in', '->limitSignInAttempts(', 'checks'])]
    public function testStopAtAFault(string $fault, string $sentence, string $last): void
    {
        $steps = self::steps("/faults/{$fault}", $sentence);

        self::assertSame($last, array_last($steps));
    }

    /** @return list<string> */
    private static function steps(string $project, string $refusal = ''): array
    {
        $settings = new CoreSettings([
            'DATABASE_URL' => TestDatabase::empty('sqlite:')->address,
            'TRUSTED_PROXIES' => 'none',
        ]);
        $start = Steps::ofAStart();
        $start->enter(StartStep::Discovery);

        try {
            $folder = new ProjectFolder(dirname(__DIR__, 2) . "/Witness{$project}");
            new CompositionRoot($settings, $folder)->server($start);
            self::assertSame('', $refusal);
        } catch (LogicException $refused) {
            self::assertStringContainsString($refusal, $refused->getMessage());
            self::assertNotSame('', $refusal);
        }

        $start->record();

        return str_replace(['step.', '_ms'], '', array_keys($start->fields()));
    }
}
