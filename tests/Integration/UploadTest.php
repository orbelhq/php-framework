<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use LogicException;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use Orbel\Container\Container;
use Orbel\Data\Storage;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Http\Input;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Router;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\JsonPath;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class UploadTest extends TestCase
{
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAAS'
        . 'UVORK5CYII=';

    private string $path;

    private Application $app;

    #[Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/orbel-upload-' . bin2hex(random_bytes(4));
        $container = new Container();
        $container->instance(Storage::class, new Storage($this->path));
        $this->app = new Application($container);
        $this->app->routes(static fn(Router $router) => $router->version(1, self::v1(...)));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->path);
    }

    private static function v1(Router $router): void
    {
        $router->post('/avatars', self::avatar(...))
            ->rules(['photo' => 'required|image|max:100', 'title' => 'string', 'rank' => 'integer']);
    }

    /**
     * Stores the photo, and answers its path with the other fields.
     *
     * @return array{path: string, title: string, rank: mixed}
     */
    private static function avatar(Input $input, Storage $storage): array
    {
        return [
            'path' => $storage->upload($input->file('photo') ?? throw new LogicException(), 'avatars'),
            'title' => $input->string('title'),
            'rank' => $input->get('rank'),
        ];
    }

    public function testAnImageIsStoredUnderARandomName(): void
    {
        $response = $this->upload((string) base64_decode(self::PNG, true), '../../evil.png');
        $path = JsonPath::at($response->json(), 'data.path');
        $path = is_string($path) ? $path : '';

        self::assertSame(201, $response->status());
        self::assertMatchesRegularExpression('#^uploads/avatars/[0-9a-f]{16}\.png$#', $path);
        self::assertFileExists($this->path . '/' . $path);
        self::assertSame(0o600, fileperms($this->path . '/' . $path) & 0o777);
        self::assertSame(['path' => $path, 'title' => 'Me', 'rank' => 3], JsonPath::at($response->json(), 'data'));
    }

    #[TestWith(['shell.php'])]
    #[TestWith(['page.shtml'])]
    #[TestWith(['page.xht'])]
    #[TestWith(['feed.xml'])]
    #[TestWith(['.htaccess'])]
    public function testAnImageTakesTheExtensionOfItsContentNeverARunnableOne(string $name): void
    {
        $response = $this->upload((string) base64_decode(self::PNG, true), $name);
        $path = JsonPath::at($response->json(), 'data.path');

        self::assertSame(201, $response->status());
        self::assertMatchesRegularExpression('#^uploads/avatars/[0-9a-f]{16}\.png$#', is_string($path) ? $path : '');
    }

    /**
     * @param array<array-key, mixed> $form
     */
    #[TestWith([['title' => "A\xffB"]])]
    #[TestWith([['tags' => ['ok', "\xc3"]]])]
    #[TestWith([["\xff" => 'name']])]
    #[TestWith([['tags' => ["\xff" => 'a']]])]
    public function testAFormWhoseTextIsNotUtf8IsABadRequest(array $form): void
    {
        $response = $this->upload((string) base64_decode(self::PNG, true), 'me.png', $form);

        self::assertSame(
            [400, 'Send the query and the fields of a form as UTF-8 text.'],
            [$response->status(), $response->json()['detail'] ?? null],
        );
    }

    public function testAFormOfUtf8IsRead(): void
    {
        $response = $this->upload((string) base64_decode(self::PNG, true), 'me.png', ['title' => 'Zoë', 'rank' => '3']);

        self::assertSame([201, 'Zoë'], [$response->status(), JsonPath::at($response->json(), 'data.title')]);
    }

    public function testAFileWhoseFieldNameIsNotUtf8IsABadRequest(): void
    {
        $response = $this->upload((string) base64_decode(self::PNG, true), 'me.png', field: "\xff");

        self::assertSame(
            [400, 'Send the query and the fields of a form as UTF-8 text.'],
            [$response->status(), $response->json()['detail'] ?? null],
        );
    }

    public function testAFileThatIsNotAnImageIsRefused(): void
    {
        $response = $this->upload('<?php echo 1;', 'photo.png');
        $errors = ['photo' => ['The photo field must be a JPEG, PNG, GIF or WebP image.']];

        self::assertSame(422, $response->status());
        self::assertSame($errors, JsonPath::at($response->json(), 'errors'));
    }

    public function testARouteWithAFileNamesTheFormInItsRefusal(): void
    {
        $request = new ServerRequest('POST', '/v1/avatars', ['Content-Type' => 'text/plain']);
        $response = new TestResponse($this->app->handle($request));

        self::assertSame(415, $response->status());
        self::assertSame(
            'Send the body as application/json, or multipart/form-data with files.',
            $response->json()['detail'] ?? null,
        );
    }

    public function testOpenApiDescribesAFormWithABinaryField(): void
    {
        $document = new OpenApi()->document($this->app->router->routes, 'Shop', '1.0.0');
        $content = JsonPath::at($document['paths'], '/v1/avatars.post.requestBody.content');

        self::assertSame(['multipart/form-data'], array_keys(is_array($content) ? $content : []));
        self::assertSame(
            ['type' => 'string', 'format' => 'binary', 'description' => 'At most 100 KB'],
            JsonPath::at($content, 'multipart/form-data.schema.properties.photo'),
        );
    }

    /**
     * @param array<array-key, mixed> $form
     */
    private function upload(
        string $content,
        string $name,
        array $form = ['title' => 'Me', 'rank' => '3'],
        string $field = 'photo',
    ): TestResponse {
        $file = new UploadedFile(Stream::create($content), strlen($content), UPLOAD_ERR_OK, $name, 'image/png');
        $request = new ServerRequest('POST', '/v1/avatars', ['Content-Type' => 'multipart/form-data; boundary=x'])
            ->withParsedBody($form)
            ->withUploadedFiles([$field => $file]);

        return new TestResponse($this->app->handle($request));
    }
}
