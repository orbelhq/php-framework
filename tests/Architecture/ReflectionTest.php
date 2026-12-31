<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use FilesystemIterator;
use Orbel\Application\ViewFields;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Domain\ValueFields;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Observability\Metrics\Steps;
use Orbel\Tests\Persistence\TestDatabase;
use PhpToken;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionProperty;
use Witness\Parcels\Application\ParcelView;

final class ReflectionTest extends TestCase
{
    private const string FOLDER = __DIR__ . '/../../src/';

    private const string QUESTION
        = '/\Aget(Attributes|Constructor|Methods?|Parameters|Propert(y|ies)|ReturnType|Type)\z/';

    /** No request comes here: the start does all their work. */
    private const array FILES_OF_THE_START = [
        'Application/ActionMethod.php',
        'Application/ActionSignature.php',
        'Application/ViewConstructor.php',
        'Application/ViewField.php',
        'Composition/Container/Container.php',
        'Composition/Container/StateCheck.php',
        'Composition/Discovery/ProjectClasses.php',
        'Composition/Discovery/ProjectFolder.php',
        'Composition/Discovery/Summary/FieldSummary.php',
        'Files/AcceptedFiles.php',
        'Jobs/Events/EventFields.php',
        'Jobs/Events/EventReader.php',
        'Notifications/NotificationChannels.php',
        'Http/OpenApi/ViewSchemas.php',
        'Persistence/Mapping/MappingReader.php',
        'Routing/ViewCheck.php',
        'Validation/Limits.php',
        'Validation/Reader/TypeReader.php',
        'Validation/Schema/FieldNotes.php',
    ];

    /** The rest of their class answers the requests. */
    private const array FUNCTIONS_OF_THE_START = [
        'Application/ViewFields.php read()',
        'Domain/ValueFields.php readAtTheStart()',
        'Persistence/Aggregate/RecordedEvents.php __construct()',
        'Persistence/Database.php __construct()',
        'Persistence/Mapping/Mapping.php __construct()',
        'Persistence/Mapping/Mappings.php __construct()',
        'Validation/Reader/ObjectReader.php __construct()',
    ];

    public function testReadsAClassOnlyAtTheStart(): void
    {
        $entries = new RecursiveDirectoryIterator(self::FOLDER, FilesystemIterator::SKIP_DOTS);
        $found = [];

        foreach (array_keys(iterator_to_array(new RecursiveIteratorIterator($entries))) as $path) {
            $name = substr((string) $path, strlen(self::FOLDER));

            if (str_ends_with($name, '.php') && !in_array($name, self::FILES_OF_THE_START, true)) {
                array_push($found, ...self::questions($name));
            }
        }

        sort($found);

        self::assertSame(self::FUNCTIONS_OF_THE_START, array_values(array_unique($found)));
    }

    /** What a class of `src/` is made of is known before the first request, which then adds nothing. */
    #[RunInSeparateProcess]
    public function testKnowsTheClassesOfAProjectBeforeItsFirstRequest(): void
    {
        $settings = new CoreSettings([
            'DATABASE_URL' => TestDatabase::empty('sqlite:')->address,
            'ENVIRONMENT' => 'local',
        ]);
        $project = new ProjectFolder(dirname(__DIR__) . '/Witness');
        $migrate = CompositionRoot::commands($settings, $project)['migrate'] ?? self::fail();
        $migrate()->run([], static function (): void {});
        $app = new CompositionRoot($settings, $project)->app(Steps::ofAStart());
        $known = self::known();

        $body = '{"trackingNumber":"AB12345678","sender":"Ada","label":"Books"}';
        $json = ['content-type' => 'application/json'];
        $request = new Request('POST', '/v1/parcels', $json, IncomingBody::of($body));
        $registered = $app->handle($request, Steps::ofARequest());
        $address = $registered->headers['Location'] ?? '';
        $read = $app->handle(new Request('GET', $address, [], IncomingBody::of('')), Steps::ofARequest());

        self::assertSame([201, 200], [$registered->status, $read->status]);
        self::assertArrayHasKey(ParcelView::class, $known[0]);
        self::assertSame($known, self::known());
    }

    /** @return array{array<mixed>, array<mixed>} */
    private static function known(): array
    {
        return [
            (array) new ReflectionProperty(ViewFields::class, 'known')->getValue(),
            (array) new ReflectionProperty(ValueFields::class, 'names')->getValue(),
        ];
    }

    /** @return list<string> the functions that ask PHP how a class is made */
    private static function questions(string $name): array
    {
        $tokens = PhpToken::tokenize((string) file_get_contents(self::FOLDER . $name), TOKEN_PARSE);
        $tokens = array_values(array_filter($tokens, static fn(PhpToken $token): bool => !$token->isIgnorable()));
        [$function, $found] = ['', []];

        foreach ($tokens as $place => $token) {
            $before = $tokens[$place - 1] ?? null;
            $function = $before?->is(T_FUNCTION) === true && $token->is(T_STRING) ? $token->text : $function;

            if (self::isQuestion($token, $before)) {
                $found[] = "{$name} {$function}()";
            }
        }

        return $found;
    }

    private static function isQuestion(PhpToken $token, ?PhpToken $before): bool
    {
        return $before?->is(T_NEW) === true && str_starts_with($token->text, 'Reflection')
            || $before?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]) === true
            && preg_match(self::QUESTION, $token->text) === 1;
    }
}
