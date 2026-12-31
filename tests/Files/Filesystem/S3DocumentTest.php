<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Filesystem;

use Orbel\Files\Filesystem\S3Document;
use PHPUnit\Framework\TestCase;

final class S3DocumentTest extends TestCase
{
    public function testReadsTheCodeOfARefusal(): void
    {
        self::assertSame('NoSuchBucket', new S3Document('<Error><Code>NoSuchBucket</Code></Error>')->code());
    }

    public function testFindsNothingInAnotherDocument(): void
    {
        $document = new S3Document('Bad gateway');

        self::assertSame(['', [], false], [$document->code(), $document->keysAfter(''), $document->hasMoreKeys()]);
    }

    public function testNeverReadsAFileOfTheServer(): void
    {
        $xml = '<!DOCTYPE a [<!ENTITY file SYSTEM "file:///etc/hostname">]><Error><Code>&file;</Code></Error>';

        self::assertSame('', new S3Document($xml)->code());
    }
}
