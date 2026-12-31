<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use InvalidArgumentException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ProjectCommandsTest extends TestCase
{
    #[TestWith(['serve'])]
    #[TestWith(['worker'])]
    #[TestWith(['migrate'])]
    #[TestWith(['backup'])]
    #[TestWith(['restore'])]
    #[TestWith(['jobs'])]
    #[TestWith(['feature'])]
    #[TestWith(['run'])]
    public function testStartsNoWordWithASettingThatAClassOfTheProjectRefuses(string $word): void
    {
        $settings = new CoreSettings([
            'DATABASE_URL' => TestDatabase::empty('sqlite:')->address,
            'ENVIRONMENT' => 'local',
            'DELIVERY_URL' => 'https://deliveries.example.com',
            'DELIVERY_ATTEMPTS' => 'three',
            'DELIVERY_IS_TEST' => 'true',
        ]);
        $project = new ProjectFolder(dirname(__DIR__) . '/Witness/project-settings');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('DELIVERY_ATTEMPTS');

        (CompositionRoot::commands($settings, $project)[$word] ?? self::fail('The word is missing.'))();
    }
}
