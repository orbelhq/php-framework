<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Generator;
use LogicException;
use Orbel\Config\S3Settings;
use Orbel\Files\FileStoreUnavailable;
use Orbel\Files\TemporaryFile;

/**
 * What S3, R2 and the compatible services do with a bucket: curl signs each call.
 *
 * https://docs.aws.amazon.com/AmazonS3/latest/API/sig-v4-header-based-auth.html
 *
 * @internal
 */
final readonly class S3Bucket
{
    private const int SECONDS_TO_CONNECT = 3;

    /** @param list<string> $privateHosts each `machine:port` of the network of the project */
    public function __construct(
        private S3Settings $settings,
        private array $privateHosts,
        private int $secondsOfSilence = Silence::MOST_SECONDS,
    ) {}

    public function put(string $key, TemporaryFile $content): void
    {
        $sha256 = $content->sha256();
        $this->call("/{$key}", [
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $content->fromTheStart(),
            CURLOPT_INFILESIZE => $content->size(),
            // S3 compares it with what it receives. "Expect" would make a small file wait.
            CURLOPT_HTTPHEADER => ["x-amz-content-sha256: {$sha256}", 'Expect:'],
        ])->finish();
    }

    /** @return Generator<string> */
    public function get(string $key): Generator
    {
        return $this->call("/{$key}")->pieces();
    }

    /** S3 also answers yes when nothing has this key. */
    public function delete(string $key): void
    {
        $this->call("/{$key}", [CURLOPT_CUSTOMREQUEST => 'DELETE'])->finish();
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
        $answer = new S3Document($this->call($target)->document());

        return $answer->isList() ? $answer : throw new ServiceFailed('S3 answered something else than its files.');
    }

    /**
     * @param string $target what follows the bucket in the address
     * @param array<int, mixed> $options
     */
    private function call(string $target, array $options = []): S3Transfer
    {
        $address = $this->address($target);
        $curl = curl_init($address->url);
        curl_setopt_array($curl, $options + [
            CURLOPT_AWS_SIGV4 => "aws:amz:{$this->settings->region}:s3",
            CURLOPT_USERNAME => $this->settings->accessKeyId,
            CURLOPT_PASSWORD => $this->settings->secretAccessKey,
            CURLOPT_RESOLVE => $address->resolution,
            // The settings of the system would send the call through another machine.
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT => self::SECONDS_TO_CONNECT,
        ]);

        return new S3Transfer($curl, $this->secondsOfSilence);
    }

    private function address(string $target): CheckedAddress
    {
        $bucket = rtrim($this->settings->url, '/') . '/' . rawurlencode($this->settings->bucket);

        try {
            return ServiceAddress::of($bucket . $target, $this->privateHosts)->lookUp();
        } catch (ServiceUnavailable $error) {
            throw new FileStoreUnavailable($error->getMessage(), previous: $error);
        }
    }
}
