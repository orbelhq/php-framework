<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use LogicException;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use Orbel\Container\Container;
use Orbel\Data\Storage;
use Orbel\Foundation\Application;
use Orbel\Http\Input;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestResponse;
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
        $this->app = new Application($container, new Router(), new VersionPolicy());
        $this->app->routes(static function (Router $router): void {
            $router->version(1, static function (Router $router): void {
                $router->post('/avatars', static fn(Input $input, Storage $storage): array => [
                    'path' => $storage->upload($input->file('photo') ?? throw new LogicException(), 'avatars'),
                    'title' => $input->string('title'),
                    'rank' => $input->get('rank'),
                ])->rules(['photo' => 'required|image|max:100', 'title' => 'string', 'rank' => 'integer']);
            });
        });
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = glob($this->path . '/uploads/avatars/*');

        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }

        foreach ([$this->path . '/uploads/avatars', $this->path . '/uploads', $this->path] as $directory) {
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function testAnImageIsStoredUnderARandomName(): void
    {
        $response = $this->upload((string) base64_decode(self::PNG, true), '../../evil.png');
        $path = self::at($response->json(), 'data.path');
        $path = is_string($path) ? $path : '';

        self::assertSame(201, $response->status());
        self::assertMatchesRegularExpression('#^uploads/avatars/[0-9a-f]{16}\.png$#', $path);
        self::assertFileExists($this->path . '/' . $path);
        self::assertSame(0o600, fileperms($this->path . '/' . $path) & 0o777);
        self::assertSame(['path' => $path, 'title' => 'Me', 'rank' => 3], self::at($response->json(), 'data'));
    }

    #[TestWith(['shell.php'])]
    #[TestWith(['page.shtml'])]
    #[TestWith(['page.xht'])]
    #[TestWith(['feed.xml'])]
    #[TestWith(['.htaccess'])]
    public function testAnImageTakesTheExtensionOfItsContentNeverARunnableOne(string $name): void
    {
        $response = $this->upload((string) base64_decode(self::PNG, true), $name);
        $path = self::at($response->json(), 'data.path');

        self::assertSame(201, $response->status());
        self::assertMatchesRegularExpression('#^uploads/avatars/[0-9a-f]{16}\.png$#', is_string($path) ? $path : '');
    }

    public function testAFileThatIsNotAnImageIsRefused(): void
    {
        $response = $this->upload('<?php echo 1;', 'photo.png');
        $errors = ['photo' => ['The photo field must be a JPEG, PNG, GIF or WebP image.']];

        self::assertSame(422, $response->status());
        self::assertSame($errors, self::at($response->json(), 'errors'));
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
        $document = new OpenApi('Shop', '1.0.0')->document($this->app->router()->routes());
        $content = self::at($document['paths'], '/v1/avatars.post.requestBody.content');

        self::assertSame(['multipart/form-data'], array_keys(is_array($content) ? $content : []));
        self::assertSame(
            ['type' => 'string', 'format' => 'binary', 'description' => 'At most 100 KB'],
            self::at($content, 'multipart/form-data.schema.properties.photo'),
        );
    }

    private static function at(mixed $value, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            $value = is_array($value) ? $value[$key] ?? null : null;
        }

        return $value;
    }

    private function upload(string $content, string $name): TestResponse
    {
        $file = new UploadedFile(Stream::create($content), strlen($content), UPLOAD_ERR_OK, $name, 'image/png');
        $request = new ServerRequest('POST', '/v1/avatars', ['Content-Type' => 'multipart/form-data; boundary=x'])
            ->withParsedBody(['title' => 'Me', 'rank' => '3'])
            ->withUploadedFiles(['photo' => $file]);

        return new TestResponse($this->app->handle($request));
    }
}
