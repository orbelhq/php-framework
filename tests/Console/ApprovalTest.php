<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use LogicException;
use Orbel\Console\Approval;
use Orbel\Console\Fingerprint;
use Orbel\Tests\NewProject;
use Override;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ApprovalTest extends TestCase
{
    private string $root = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = NewProject::with('src/Shop/Domain/Order.php', '<?php');
        $approved = new Fingerprint($this->root);
        $this->write('approved.json', (string) json_encode([
            'code' => $approved->code(),
            'migrations' => $approved->migrations(),
        ]));
    }

    #[DoesNotPerformAssertions]
    public function testAcceptsWhatWasApproved(): void
    {
        new Approval($this->root)->refuseUnapproved();
    }

    public function testRefusesACodeThatNobodyApproved(): void
    {
        unlink("{$this->root}/approved.json");

        $this->expectRefusal('Nobody approved this code');
    }

    public function testRefusesACodeThatChangedAfterwards(): void
    {
        $this->write('src/Shop/Domain/Order.php', '<?php // changed');

        $this->expectRefusal('This code is not the one that was approved');
    }

    public function testRefusesAMigrationThatNobodyApproved(): void
    {
        $this->write('migrations/20990101_000000_create_shelves.sql', 'CREATE TABLE shelves (id INTEGER)');

        $this->expectRefusal('20990101_000000_create_shelves.sql is not a migration that was approved');
    }

    public function testRefusesAMigrationThatChangedAfterwards(): void
    {
        $this->write('migrations/' . NewProject::LOCKS, 'DROP TABLE orders');

        $this->expectRefusal(NewProject::LOCKS . ' is not a migration that was approved');
    }

    #[TestWith([''])]
    #[TestWith(['{"code":'])]
    #[TestWith(['"approved"'])]
    public function testRefusesAFileThatIsNotAnApproval(string $content): void
    {
        $this->write('approved.json', $content);

        $this->expectRefusal('approved.json is not what `orbel approve` writes');
    }

    #[TestWith(['{}'])]
    #[TestWith(['{"code": ["x"], "migrations": null}'])]
    public function testRefusesAnApprovalOfNothing(string $content): void
    {
        $this->write('approved.json', $content);

        $this->expectRefusal('This code is not the one that was approved');
    }

    private function expectRefusal(string $reason): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("{$reason}");
        $this->expectExceptionMessageMatches('/Run `orbel approve`/');

        new Approval($this->root)->refuseUnapproved();
    }

    private function write(string $file, string $content): void
    {
        file_put_contents("{$this->root}/{$file}", $content);
    }
}
