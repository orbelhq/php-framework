<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ProjectFiles;
use Orbel\Tests\Fixtures\ProjectTestCase;
use RuntimeException;

final class ProjectFilesTest extends ProjectTestCase
{
    public function testAFileThatIsThereStopsAllOfThem(): void
    {
        $this->write('src/Mine.php', 'mine');

        try {
            ProjectFiles::create($this->project, ['src/Other.php' => 'other', 'src/Mine.php' => 'new']);
            self::fail('The second file is there.');
        } catch (RuntimeException $error) {
            self::assertSame('src/Mine.php already exists.', $error->getMessage());
        }

        self::assertSame('mine', $this->contents('src/Mine.php'));
        self::assertFileDoesNotExist($this->project . '/src/Other.php');
    }
}
