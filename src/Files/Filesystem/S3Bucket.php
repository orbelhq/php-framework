<?php

declare(strict_types=1);

namespace Orbel\Files\Filesystem;

use Generator;
use LogicException;
use Orbel\Files\FileStoreUnavailable;
use Orbel\Http\Client\ServiceFailed;

/**
 * What S3, R2 and the compatible services do with a bucket.
 *
 * @internal
 */
final readonly class S3Bucket
{
    public function __construct(private S3Client $client) {}

    /** @param resource $content */
    public function put(string $key, mixed $content): void
    {
        $this->client->call(self::path($key), S3Content::of($content)->options())->finish();
    }

    /** @param iterable<int, S3Content> $parts by number, from 1 */
    public function putParts(string $key, iterable $parts): void
    {
        new S3MultipartUpload($this->client, self::path($key))->put($parts);
    }

    /** @return Generator<string> */
    public function get(string $key): Generator
    {
        return $this->client->call(self::path($key))->pieces();
    }

    /** S3 also answers yes when nothing has this key. */
    public function delete(string $key): void
    {
        $this->client->call(self::path($key), [CURLOPT_CUSTOMREQUEST => 'DELETE'])->finish();
    }

    /** The bucket chooses some of the keys, and `#` or `\` means something in an address. */
    private static function path(string $key): string
    {
        return '/' . implode('/', array_map(rawurlencode(...), explode('/', $key)));
    }

    /** @return list<string> */
    public function keys(string $prefix): array
    {
        $keys = [];

        do {
            $last = array_last($keys) ?? $prefix;
            $page = $this->list(['prefix' => $prefix, 'start-after' => $last]);
            array_push($keys, ...$page->keysAfter($last));
        } while ($page->hasMoreKeys());

        return $keys;
    }

    /**
     * @throws FileStoreUnavailable
     * @throws ServiceFailed when S3 refuses this key or this bucket
     * @throws LogicException when the address is wrong
     */
    public function check(): void
    {
        $this->list(['max-keys' => '1']);
    }

    /** @param array<string, string> $query */
    private function list(array $query): S3Document
    {
        $all = ['list-type' => '2', ...$query];
        ksort($all);

        $target = '?' . http_build_query($all, encoding_type: PHP_QUERY_RFC3986);
        $answer = new S3Document($this->client->call($target)->document());

        return $answer->isList() ? $answer : throw new ServiceFailed('S3 answered something else than its files.');
    }
}
