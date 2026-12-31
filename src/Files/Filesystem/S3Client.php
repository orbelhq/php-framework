<?php

declare(strict_types=1);

namespace Orbel\Files\Filesystem;

use Orbel\Config\S3Settings;
use Orbel\Files\FileStoreUnavailable;
use Orbel\Http\Client\CheckedAddress;
use Orbel\Http\Client\ServiceAddress;
use Orbel\Http\Client\ServiceUnavailable;

/**
 * Calls one bucket: curl signs each call.
 *
 * https://docs.aws.amazon.com/AmazonS3/latest/API/sig-v4-header-based-auth.html
 *
 * @internal
 */
final readonly class S3Client
{
    private const int SECONDS_TO_CONNECT = 3;

    /** @param list<string> $privateHosts each `machine:port` of the network of the project */
    public function __construct(
        private S3Settings $settings,
        private array $privateHosts,
        private int $secondsOfSilence = Silence::MOST_SECONDS,
    ) {}

    /**
     * @param string $target what follows the bucket in the address
     * @param array<int, mixed> $options
     */
    public function call(string $target, array $options = [], ?int $secondsOfSilence = null): S3Transfer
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

        return new S3Transfer($curl, $secondsOfSilence ?? $this->secondsOfSilence);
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
