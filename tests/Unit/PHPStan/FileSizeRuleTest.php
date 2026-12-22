<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\FileSizeRule;
use Orbel\Tests\Fixtures\GeneratedProject;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<FileSizeRule>
 */
final class FileSizeRuleTest extends RuleTestCase
{
    public function testALineHasAtMost120Characters(): void
    {
        $this->analyse([self::fixtures() . '/Wide.php'], [
            ['The line has 121 characters, 120 at most.', 6],
        ]);
    }

    public function testAFileHasAtMost300Lines(): void
    {
        $this->analyse([self::fixtures() . '/Long.php', self::fixtures() . '/AtTheLimit.php'], [
            ['The file has 301 lines, 300 at most.', 1],
        ]);
    }

    public function testTheGeneratedCodeKeepsTheRuleWhateverTheNameAndTheFields(): void
    {
        GeneratedProject::check(fn(array $files) => $this->analyse($files, []));
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new FileSizeRule();
    }

    private static function fixtures(): string
    {
        return dirname(__DIR__, 3) . '/fixtures/PHPStan';
    }
}
