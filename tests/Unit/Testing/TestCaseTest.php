<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Testing;

use Orbel\Data\SqlTable;
use Orbel\Data\Storage;
use Orbel\Domain\RefusedException;
use Orbel\Testing\TestCase;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\AssertionFailedError;

final class TestCaseTest extends TestCase
{
    private static string $project;

    #[Override]
    public static function setUpBeforeClass(): void
    {
        self::$project = sys_get_temp_dir() . '/orbel-testcase-' . bin2hex(random_bytes(4));
        mkdir(self::$project . '/routes', 0o777, true);
        file_put_contents(
            self::$project . '/routes/v1.php',
            ProjectFile::routes("\$router->resource('notes', ['title' => 'required|string|unique:notes']);"),
        );
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        unlink(self::$project . '/routes/v1.php');
        rmdir(self::$project . '/routes');
        rmdir(self::$project);
    }

    public function testRequestsAndAssertionsChain(): void
    {
        $this->post('/v1/notes', ['title' => 'Buy milk'])->assertCreated()->assertJsonPath('data.id', 1);
        $this->get('/v1/notes')->assertOk()->assertJsonPath('data.0.title', 'Buy milk');
        $this->patch('/v1/notes/1', ['title' => 'Buy bread'])->assertOk()
            ->assertJson(['data' => ['id' => 1, 'title' => 'Buy bread']]);
        $this->post('/v1/notes', [])->assertUnprocessable()->assertHeader('Content-Type', 'application/problem+json');
        $this->delete('/v1/notes/1')->assertNoContent();
        $this->get('/v1/notes/1')->assertNotFound();
    }

    public function testEachTestStartsWithAnEmptyStorage(): void
    {
        $this->get('/v1/notes')->assertOk()->assertJsonPath('data', []);
    }

    public function testAWriteThatSkipsTheUniqueRuleIsRefusedToo(): void
    {
        $this->post('/v1/notes', ['title' => 'Buy milk'])->assertCreated();

        $this->expectExceptionObject(new RefusedException(SqlTable::CONFLICT));
        $this->app()->container->make(Storage::class)->table('notes')->insert(['title' => 'Buy milk']);
    }

    public function testAWrongStatusFailsWithTheBody(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('Expected status 200, got 404');

        $this->get('/v1/notes/9')->assertOk();
    }

    public function testAMissingJsonPathFails(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('No "data.missing" in the JSON body.');

        $this->get('/v1/notes')->assertJsonPath('data.missing', 1);
    }

    public function testTheAppIsBuiltOncePerTest(): void
    {
        self::assertSame($this->app(), $this->app());
    }

    public function testTheStorageIsATemporaryFolderRemovedAfterTheTest(): void
    {
        $storage = $this->createdStorage();

        self::assertMatchesRegularExpression('#/orbel-test-[0-9a-f]{12}$#', $storage);
        self::assertFileExists($storage . '/data/notes.json');
        self::assertDirectoryDoesNotExist(self::$project . '/storage');

        $this->tearDown();

        self::assertDirectoryDoesNotExist($storage);
    }

    /**
     * The one storage folder that a write of the test creates.
     */
    private function createdStorage(): string
    {
        $before = $this->storages();
        $this->client()->post('/v1/notes', ['title' => 'Buy milk'])->assertCreated();
        $created = array_values(array_diff($this->storages(), $before));
        self::assertCount(1, $created);

        return $created[0];
    }

    /**
     * @return list<string>
     */
    private function storages(): array
    {
        $folders = glob(sys_get_temp_dir() . '/orbel-test-*');
        self::assertIsArray($folders);

        return $folders;
    }

    #[Override]
    protected function basePath(): string
    {
        return self::$project;
    }
}
