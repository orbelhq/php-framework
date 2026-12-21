<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\Legacy;
use Orbel\PHPStan\NamingRule;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NamingRule>
 */
final class NamingRuleTest extends RuleTestCase
{
    /** @var list<string> */
    private array $legacy = [];

    public function testAVagueWordInAnyNameIsRefused(): void
    {
        $this->analyse([self::fixtures() . '/UserManager.php'], [
            ['The name "UserManager" is vague (manager): name what it holds or does.', 7],
            ['The name "items" is vague (items): name what it holds or does.', 9],
            ['The name "getData" is vague (data): name what it holds or does.', 11],
            ['The name "tmpPath" is vague (tmp): name what it holds or does.', 11],
            ['The name "data" is vague (data): name what it holds or does.', 13],
            ['The name "tmpPath" is vague (tmp): name what it holds or does.', 13],
            ['The name "data" is vague (data): name what it holds or does.', 16],
            ['The name "format_misc" is vague (misc): name what it holds or does.', 20],
        ]);
    }

    public function testTheWordsOfANameAreSplitOnCaseDigitsAndUnderscores(): void
    {
        $this->analyse([self::fixtures() . '/VagueWords.php'], [
            ['The name "Thing" is vague (thing): name what it holds or does.', 9],
            ['The name "HTTPData" is vague (data): name what it holds or does.', 14],
            ['The name "data2" is vague (data): name what it holds or does.', 16],
            ['The name "datas" is vague (datas): name what it holds or does.', 18],
        ]);
    }

    public function testALegacyFunctionKeepsItsNameAndParametersButNotItsVariables(): void
    {
        $this->legacy = ['Orbel\\Fixtures\\PHPStan\\UserManager::getData', 'Orbel\\Fixtures\\PHPStan\\format_misc'];

        $this->analyse([self::fixtures() . '/UserManager.php'], [
            ['The name "UserManager" is vague (manager): name what it holds or does.', 7],
            ['The name "items" is vague (items): name what it holds or does.', 9],
            ['The name "data" is vague (data): name what it holds or does.', 13],
            ['The name "data" is vague (data): name what it holds or does.', 16],
        ]);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new NamingRule(new Legacy($this->legacy));
    }

    private static function fixtures(): string
    {
        return dirname(__DIR__, 3) . '/fixtures/PHPStan';
    }
}
