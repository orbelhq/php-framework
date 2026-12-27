<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use App\Orders\OrderModule;
use ArrayObject;
use LogicException;
use Orbel\Filesystem\Files;
use Orbel\Foundation\Application;
use Orbel\Foundation\Domains;
use Orbel\Routing\Endpoint;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\ProjectTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The cases of `domains.json`, that every core proves, then what is of PHP alone.
 *
 * @phpstan-type DomainCase array{name: string, opened: int, domains: array<string, list<string>>,
 *     served?: array<int, list<string>>, pending?: list<string>, refused?: true}
 */
final class DomainsTest extends ProjectTestCase
{
    /** The class of each kind of file, `%s` for its version. */
    private const array CLASSES = [
        'routes' => '%sRoutes',
        'module' => '%sModule',
        'controller' => 'Controller',
        'model' => '',
        'interfaces/controller' => 'Controller',
    ];

    /**
     * @return iterable<string, array{DomainCase}>
     */
    public static function cases(): iterable
    {
        $text = Files::contents(dirname(__DIR__, 2) . '/Fixtures/domains.json');
        /** @var array{cases: list<DomainCase>} $contract */
        $contract = json_decode($text, true, flags: JSON_THROW_ON_ERROR);

        foreach ($contract['cases'] as $case) {
            yield $case['name'] => [$case];
        }
    }

    /**
     * @param DomainCase $case
     */
    #[DataProvider('cases')]
    public function testEachVersionIsServedByTheEntryOfTheContract(array $case): void
    {
        $folder = $this->folderOf($case['domains']);
        $app = Api::with()->versions($case['opened']);

        if (isset($case['refused'])) {
            $this->expectException(LogicException::class);
            $this->expectExceptionMessageMatches('/ both of version 1| has no version| has a controller/');
        }

        $domains = new Domains($folder);
        $domains->serve($app);
        $pending = array_map(self::classOf(...), $case['pending'] ?? []);

        self::assertSame(self::paths($case['served'] ?? []), self::served($app));
        self::assertSame($pending, $domains->pending($app));
    }

    public function testAProjectThatOpensNoVersionHasTheFirstOne(): void
    {
        $app = Api::with();
        new Domains($this->folderOf(['users' => ['routes:1', 'routes:2']]))->serve($app);

        self::assertSame(['/v1/users/routes/1'], self::served($app));
    }

    public function testADomainIsOpenedOnceWhateverTheNumberOfVersions(): void
    {
        $calls = new ArrayObject();
        $app = Api::with()->services([ArrayObject::class => $calls])->versions(3);
        new Domains($this->folderOf(['orders' => ['module:1']]))->serve($app);

        self::assertSame([OrderModule::class], $calls->getArrayCopy());
    }

    public function testAFileThatDeclaresAnotherClassIsNamed(): void
    {
        $domains = new Domains($this->folderOf(['lamps' => ['routes:1']]));
        $this->expectExceptionObject(new LogicException(
            'The file of App\Lamps\LampRoutes does not declare this class: check its namespace and its name.',
        ));

        $domains->serve(Api::with());
    }

    #[TestWith(['routes:1', 'BrokenRoutes needs public static function all(): array'])]
    #[TestWith(['module:1', 'BrokenModule needs public static function routes(Application $app): array'])]
    public function testAnEntryThatGivesNoRoutesStopsTheStart(string $entry, string $message): void
    {
        $domains = new Domains($this->folderOf(['brokens' => [$entry]]));
        $this->expectExceptionObject(new LogicException(
            sprintf('App\Brokens\%s, which gives its routes.', $message),
        ));

        $domains->serve(Api::with());
    }

    /**
     * @param list<string> $files
     */
    #[TestWith([
        ['User.php', 'Admin.php', 'UserRoutes.php', 'AdminRoutes.php'],
        'App\Users\AdminRoutes and App\Users\UserRoutes are both of version 1: a domain has one entry for each '
            . 'version.',
    ])]
    #[TestWith([['UserV1Routes.php'], 'App\Users\UserV1Routes has no version: write V2, or none for the first one.'])]
    #[TestWith([
        ['UserRoute.php', 'Interfaces/Http/UserController.php'],
        'Users has a controller that nothing serves: write its routes in src/Users/UserRoutes.php, or its module in '
            . 'src/Users/UserModule.php.',
    ])]
    public function testWhatIsLeftOutIsNamed(array $files, string $message): void
    {
        foreach ($files as $file) {
            $this->write('empty/src/Users/' . $file, '');
        }

        $this->expectExceptionObject(new LogicException($message));

        new Domains($this->project . '/empty');
    }

    /**
     * A project with these files: only their names count.
     *
     * @param array<string, list<string>> $domains
     */
    private function folderOf(array $domains): string
    {
        $this->write('empty/src/.gitkeep', '');

        foreach ($domains as $domain => $files) {
            foreach ($files as $number => $file) {
                // Two entries of one version have two names.
                $class = str_replace('\\', '/', substr(self::classOf($domain . ' ' . $file), strlen('App\\')));
                $isTwice = array_search($file, $files, true) !== $number;
                $this->write(sprintf('empty/src/%s.php', $isTwice ? $class . 'Routes' : $class), '');
            }
        }

        return $this->project . '/empty';
    }

    /**
     * The class of a file of the contract: `App\Users\UserV2Routes` for `users routes:2`.
     */
    private static function classOf(string $file): string
    {
        [$domain, $kind, $version] = explode(' ', strtr($file . ':1', ':', ' '));
        $suffix = ['1' => ''][$version] ?? 'V' . ltrim($version, 'V');
        $folder = ucfirst($domain) . (str_contains($kind, '/') ? '\Interfaces' : '');
        $name = ucfirst(rtrim($domain, 's')) . sprintf(self::CLASSES[$kind], $suffix);

        return sprintf('App\%s\%s', $folder, $name);
    }

    /**
     * @param array<int, list<string>> $served
     *
     * @return list<string>
     */
    private static function paths(array $served): array
    {
        $paths = [];

        foreach ($served as $version => $entries) {
            foreach ($entries as $entry) {
                $paths[] = sprintf('/v%d/%s', $version, strtr($entry, ' :', '//'));
            }
        }

        return $paths;
    }

    /**
     * The paths by version, each version in the order of its routes.
     *
     * @return list<string>
     */
    private static function served(Application $app): array
    {
        $endpoints = $app->router->endpoints;
        usort($endpoints, static fn(Endpoint $one, Endpoint $other): int => $one->version <=> $other->version);

        return array_map(static fn(Endpoint $endpoint): string => $endpoint->route->path, $endpoints);
    }
}
