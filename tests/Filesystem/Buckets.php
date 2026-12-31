<?php

declare(strict_types=1);

namespace Orbel\Tests\Filesystem;

use Orbel\Config\S3Settings;
use Orbel\Files\TemporaryFile;
use Orbel\Filesystem\S3Bucket;
use Orbel\Http\Client\ServiceAddress;
use Orbel\Tests\Http\Client\Service;

final class Buckets
{
    /** @param string $name an empty bucket: `shop-files` works, and each other one fails in its own way */
    public static function named(string $name): S3Bucket
    {
        $address = Service::address(__DIR__ . '/bucket.php');
        $folder = ReceivedS3Call::folderOf(ServiceAddress::portOf($address));
        array_map(unlink(...), array_filter((array) glob("{$folder}/*"), is_string(...)));

        return self::at($address, $name);
    }

    public static function at(string $address, string $name = 'shop-files'): S3Bucket
    {
        return new S3Bucket(self::settings("http://{$address}/", $name), [$address], secondsOfSilence: 1);
    }

    public static function settings(string $url, string $name = 'shop-files'): S3Settings
    {
        return new S3Settings($url, 'auto', $name, 'shop', 'a+secret/=');
    }

    public static function file(string $text): TemporaryFile
    {
        $file = TemporaryFile::open();
        $file->write($text);

        return $file;
    }
}
