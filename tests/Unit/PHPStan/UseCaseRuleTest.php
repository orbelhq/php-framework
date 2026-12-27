<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\UseCaseRule;
use Orbel\Tests\Fixtures\RuleClasses;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<UseCaseRule>
 */
final class UseCaseRuleTest extends RuleTestCase
{
    private const string FOLDER = '/Fixtures/PHPStan/Roles/src/Sales/';

    private const string REFUSED = '() is not for a use case: it asks a port for the files, the network, the '
        . 'processes and the settings, and Infrastructure implements it.';

    public function testAUseCaseAsksAPort(): void
    {
        $this->analyse([dirname(__DIR__, 2) . self::FOLDER . 'Application/ExportSales.phps'], [
            ['getenv' . self::REFUSED, 11],
            ['curl_init' . self::REFUSED, 12],
            ['file_get_contents' . self::REFUSED, 14],
        ]);
    }

    public function testAnotherLayerIsLeftAlone(): void
    {
        $this->analyse([dirname(__DIR__, 2) . self::FOLDER . 'Domain/Receipt.phps'], []);
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        RuleClasses::load();
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new UseCaseRule(self::createReflectionProvider());
    }
}
