<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use LogicException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Console\Fingerprint;
use Orbel\Tests\NewProject;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MigrateCommandTest extends TestCase
{
    private string $root = '';

    private string $address = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = NewProject::empty();
        $this->address = TestDatabase::empty('sqlite:')->address;
    }

    /** @param array<string, string> $settings */
    #[TestWith([[]], 'a server that does not say what it is')]
    #[TestWith([['ENVIRONMENT' => 'production']], 'production')]
    #[TestWith([['ENVIRONMENT' => 'staging']], 'another server')]
    public function testCreatesNoTableOnAServerForACodeThatNobodyApproved(array $settings): void
    {
        try {
            $this->migrate($settings);
            self::fail('The code is accepted.');
        } catch (LogicException $refusal) {
            self::assertStringContainsString('orbel approve', $refusal->getMessage());
            self::assertFalse($this->hasTables());
        }
    }

    public function testCreatesTheTablesOnAServerForAnApprovedCode(): void
    {
        $approved = new Fingerprint($this->root);
        $approval = ['code' => $approved->code(), 'migrations' => $approved->migrations()];
        file_put_contents("{$this->root}/approved.json", json_encode($approval));

        $this->migrate(['ENVIRONMENT' => 'production']);

        self::assertTrue($this->hasTables());
    }

    public function testFindsTheFileInTheFolderOfTheProjectFromAnyFolder(): void
    {
        touch("{$this->root}/app.db");
        $this->address = "sqlite:{$this->root}/app.db";

        $this->migrate(['ENVIRONMENT' => 'local', 'DATABASE_URL' => 'sqlite://app.db']);

        self::assertTrue($this->hasTables());
    }

    public function testCreatesTheTablesOfADeveloperBeforeTheApproval(): void
    {
        $this->migrate(['ENVIRONMENT' => 'local']);

        self::assertTrue($this->hasTables());
    }

    /** @param array<string, string> $settings */
    private function migrate(array $settings): void
    {
        $settings += ['DATABASE_URL' => $this->address, 'TRUSTED_PROXIES' => 'none'];
        $commands = CompositionRoot::commands(new CoreSettings($settings), new ProjectFolder($this->root));

        ($commands['migrate'] ?? self::fail('No command.'))()->run([], static function (): void {});
    }

    private function hasTables(): bool
    {
        $names = new PDO($this->address)->prepare('SELECT name FROM sqlite_master');
        $names->execute();

        return $names->fetchColumn() !== false;
    }
}
