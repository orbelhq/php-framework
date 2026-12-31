<?php

declare(strict_types=1);

namespace Orbel\Files\Filesystem;

use Orbel\Observability\Log;
use Throwable;

/**
 * Sends a large copy in several parts: S3 refuses more than 5 GB in one call.
 *
 * https://docs.aws.amazon.com/AmazonS3/latest/userguide/mpuoverview.html
 *
 * @internal
 */
final readonly class S3MultipartUpload
{
    /** S3 needs several minutes to join the parts of a large file. */
    private const int SECONDS_TO_JOIN = 600;

    /** @param string $path the one of the file, after the bucket */
    public function __construct(private S3Client $client, private string $path) {}

    /** @param iterable<int, S3Content> $parts by number, from 1 */
    public function put(iterable $parts): void
    {
        $id = $this->start();

        try {
            $this->join($id, $this->send($id, $parts));
        } catch (Throwable $error) {
            $this->abort($id);

            throw $error;
        }
    }

    /** @return string its identifier, as an address writes it */
    private function start(): string
    {
        $answer = $this->client->call("{$this->path}?uploads=", [
            CURLOPT_POSTFIELDS => '',
            // Without it, curl says that the file is a form.
            CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream'],
        ]);

        return rawurlencode(new S3Document($answer->document())->uploadId());
    }

    /**
     * @param iterable<int, S3Content> $parts
     * @return array<int, string> the ETag of each one, by number
     */
    private function send(string $id, iterable $parts): array
    {
        $tags = [];

        foreach ($parts as $number => $part) {
            $target = "{$this->path}?partNumber={$number}&uploadId={$id}";
            $tags[$number] = $this->client->call($target, $part->options())->tag();
        }

        return $tags;
    }

    /** @param array<int, string> $tags */
    private function join(string $id, array $tags): void
    {
        $parts = '';

        foreach ($tags as $number => $tag) {
            $escaped = htmlspecialchars($tag, ENT_XML1);
            $parts .= "<Part><PartNumber>{$number}</PartNumber><ETag>{$escaped}</ETag></Part>";
        }

        $answer = $this->client->call("{$this->path}?uploadId={$id}", [
            CURLOPT_POSTFIELDS => '<CompleteMultipartUpload xmlns="http://s3.amazonaws.com/doc/2006-03-01/">'
                . "{$parts}</CompleteMultipartUpload>",
            CURLOPT_HTTPHEADER => ['Content-Type: application/xml'],
        ], self::SECONDS_TO_JOIN);

        new S3Document($answer->document())->refuseUnjoinedFile();
    }

    /** S3 keeps the parts, and asks money for them, until somebody aborts the upload. */
    private function abort(string $id): void
    {
        try {
            $this->client->call("{$this->path}?uploadId={$id}", [CURLOPT_CUSTOMREQUEST => 'DELETE'])->finish();
        } catch (Throwable $error) {
            Log::exception($error);
        }
    }
}
