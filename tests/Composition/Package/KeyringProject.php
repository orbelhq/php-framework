<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package;

use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\Substitutes;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Observability\Metrics\Steps;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Persistence\Row;
use Orbel\Tests\NewProject;
use Orbel\Tests\Persistence\TestDatabase;

/** A project with the fake package `keyring`, where Ada has the key `k1` of the front door. */
final readonly class KeyringProject
{
    public const string FILE = 'src/Shop/EntryPoints/Keyrings.php';

    private const array TABLES = [
        TableModel::UserSessions,
        TableModel::SessionRevocations,
        TableModel::SessionStore,
        TableModel::PendingSignIns,
        TableModel::MfaEnrollments,
        TableModel::BackgroundJobs,
        TableModel::Cache,
    ];

    public CompositionRoot $root;

    /** @param array<string, string> $settings */
    public function __construct(
        public TestDatabase $database,
        string $folder,
        array $settings = [],
        ?Substitutes $substitutes = null,
    ) {
        InstalledPackage::in('orbel/keyring', __DIR__ . '/Keyring');
        $migration = (string) file_get_contents(__DIR__ . '/Keyring/stubs/create_door_keys.sql');
        file_put_contents(
            "{$folder}/migrations/20261231_000009_create_door_keys.sql",
            "{$migration}INSERT INTO door_keys (code, user_id) VALUES ('k1', 'ada');",
        );
        $settings += self::settings($database->address);
        $core = new CoreSettings($settings);
        $this->root = new CompositionRoot($core, new ProjectFolder($folder), $substitutes);
        $this->root->commands->migrate($core)->run([], static function (): void {});
    }

    /** @return array<string, string> */
    public static function settings(string $database): array
    {
        return ['DATABASE_URL' => $database, 'ENVIRONMENT' => 'local'];
    }

    /** @param string $lines the name of the file that holds the lines of the project */
    public static function folder(string $lines = 'Keyrings.php'): string
    {
        $folder = NewProject::with(self::FILE, (string) file_get_contents(__DIR__ . "/Keyring/{$lines}"));

        foreach (self::TABLES as $position => $table) {
            copy($table->file(), "{$folder}/migrations/20261231_00000{$position}_{$table->value}");
        }

        return $folder;
    }

    /** @param string $class the name of a class of `Office/src/Staff/Infrastructure` */
    public static function folderWith(string $class, string $lines = 'Keyrings.php'): string
    {
        $folder = self::folder($lines);
        mkdir("{$folder}/src/Staff/Infrastructure", recursive: true);
        $file = "src/Staff/Infrastructure/{$class}.php";
        copy(__DIR__ . "/Office/{$file}", "{$folder}/{$file}");

        return $folder;
    }

    public function signIn(): OutgoingResponse
    {
        return $this->post('/v1/key-sessions', '{"door": "front", "code": "k1"}');
    }

    public function post(string $address, string $body, string $token = ''): OutgoingResponse
    {
        $headers = ['content-type' => 'application/json', 'authorization' => $token];
        $request = new Request('POST', $address, $headers, IncomingBody::of($body));

        return $this->root->app(Steps::ofAStart())->handle($request, Steps::ofARequest());
    }

    public function get(string $address): OutgoingResponse
    {
        $request = new Request('GET', $address, [], IncomingBody::of(''));

        return $this->root->app(Steps::ofAStart())->handle($request, Steps::ofARequest());
    }

    public function runLoseKey(): void
    {
        $this->root->runAction()->result('LoseKey', ['userId' => 'ada']);
    }

    /**
     * @param literal-string $column
     * @return list<string> the texts of this column in the table of the package
     */
    public function keys(string $column): array
    {
        return self::texts($this->database, "SELECT {$column} AS found FROM door_keys");
    }

    /**
     * @param literal-string $sql
     * @return list<string>
     */
    public static function texts(TestDatabase $database, string $sql): array
    {
        return array_map(static fn(Row $row): string => $row->text('found'), $database->reads()->rows($sql));
    }
}
