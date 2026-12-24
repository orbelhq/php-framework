<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use Orbel\Filesystem\Folders;
use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\Avatars\AvatarController;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class UploadTest extends TestCase
{
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAAS'
        . 'UVORK5CYII=';

    private string $folder;

    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-upload-' . bin2hex(random_bytes(4));
        $this->client = new TestClient(Api::with(['UPLOAD_PATH' => $this->folder, 'APP_DEBUG' => 'true'])->version(1, [
            Route::post('/avatars', [AvatarController::class, 'create']),
        ]));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    #[TestWith(['../../evil.png'])]
    #[TestWith(['shell.php'])]
    #[TestWith(['page.shtml'])]
    #[TestWith(['.htaccess'])]
    public function testAnImageIsStoredUnderARandomNameWithTheExtensionOfItsContent(string $name): void
    {
        $sent = ['title' => 'Zoë', 'rank' => '3'];
        /** @var array{data: array{path: string}} $answer */
        $answer = $this->upload(self::photo(name: $name), $sent)->assertOk()->json();
        $path = $answer['data']['path'];

        self::assertMatchesRegularExpression('#^uploads/avatars/[0-9a-f]{32}\.png$#', $path);
        $file = $this->folder . '/' . substr($path, strlen('uploads/'));
        self::assertStringEqualsFile($file, base64_decode(self::PNG, true));
        self::assertSame(0o600, fileperms($file) & 0o777);
        self::assertSame(['data' => ['path' => $path, 'title' => 'Zoë', 'rank' => 3]], $answer);
    }

    public function testTextThatIsNotUtf8IsRefused(): void
    {
        $this->upload(self::photo(), ['title' => "A\xffB"])->assertInvalid('title');
    }

    public function testAPatchThatTakesFilesSaysSo(): void
    {
        $client = new TestClient(Api::of([Route::patch('/avatars', [AvatarController::class, 'create'])]));
        $types = 'application/json, multipart/form-data';

        $client->send(new ServerRequest('OPTIONS', '/avatars'))->assertHeader('Accept-Patch', $types);
        $client->patch('/avatars', [], ['Content-Type' => 'text/plain'])->assertHeader('Accept-Patch', $types);
    }

    public function testAFileUnderAnotherNameIsNotTheField(): void
    {
        $this->upload(['other' => self::photo()['photo']])->assertInvalid('photo');
    }

    public function testAFileThatIsNotAnImageIsRefused(): void
    {
        $this->upload(self::photo('<?php echo 1;'))
            ->assertInvalid('photo')
            ->assertJsonPath('errors.photo', ['The photo field must be a JPEG, PNG, GIF or WebP image.']);
    }

    public function testARouteWithAFileNamesTheFormInItsRefusal(): void
    {
        $this->client->send(new ServerRequest('POST', '/v1/avatars', ['Content-Type' => 'text/plain']))
            ->assertStatus(415)
            ->assertJsonPath('detail', 'Send the body as application/json, or multipart/form-data with files.');
    }

    public function testACompressedFormIsRefusedWithTheCodingThatIsRead(): void
    {
        $headers = ['Content-Type' => 'multipart/form-data; boundary=x', 'Content-Encoding' => 'gzip'];

        $this->client->send(new ServerRequest('POST', '/v1/avatars', $headers))
            ->assertStatus(415)
            ->assertHeader('Accept-Encoding', 'identity');
    }

    public function testAFormLargerThanItsRouteSaysIsRefused(): void
    {
        $route = Route::post('/avatars', [AvatarController::class, 'create'])->maxBody(1000);
        $client = new TestClient(Api::with(['UPLOAD_PATH' => $this->folder])->version(1, [$route]));
        $form = new ServerRequest('POST', '/v1/avatars', ['Content-Type' => 'multipart/form-data; boundary=x'])
            ->withParsedBody(['title' => 'Zoë', 'rank' => '3'])
            ->withUploadedFiles(self::photo());

        $client->send($form->withHeader('Content-Length', '1000'))->assertOk();
        $client->send($form->withHeader('Content-Length', '1001'))
            ->assertStatus(413)
            ->assertJsonPath('detail', 'The request body is larger than 1000 bytes.');
    }

    /**
     * PHP gives a form beyond its `post_max_size` without what it holds, 8 MiB unless it is set.
     */
    public function testAFormThatPhpDroppedIsTooLargeAndNotInvalid(): void
    {
        $headers = ['Content-Type' => 'multipart/form-data; boundary=x', 'Content-Length' => '1000000000000'];
        $form = new ServerRequest('POST', '/v1/avatars', $headers);

        $this->client->send($form)->assertStatus(413);
        $this->client->send($form->withHeader('Content-Length', '10'))->assertStatus(422);
        $this->client->send($form->withParsedBody(['title' => 'Zoë']))->assertStatus(422);
    }

    public function testOpenApiDescribesAFormWithABinaryField(): void
    {
        $this->client->get('/openapi.json')->assertJsonPath(
            'paths./v1/avatars.post.requestBody.content.multipart/form-data.schema.properties.photo',
            ['type' => 'string', 'format' => 'binary', 'description' => 'At most 100 KB.'],
        );
    }

    /**
     * @return array{photo: UploadedFile}
     */
    private static function photo(string $content = '', string $name = 'me.png'): array
    {
        $content = $content === '' ? base64_decode(self::PNG, true) : $content;

        return ['photo' => new UploadedFile(
            Stream::create($content),
            strlen($content),
            UPLOAD_ERR_OK,
            $name,
            'image/png',
        )];
    }

    /**
     * @param array<string, UploadedFile> $files
     * @param array<string, string> $fields
     */
    private function upload(array $files, array $fields = []): TestResponse
    {
        $headers = ['Content-Type' => 'multipart/form-data; boundary=x'];

        return $this->client->send(new ServerRequest('POST', '/v1/avatars', $headers)
            ->withParsedBody($fields)
            ->withUploadedFiles($files));
    }
}
