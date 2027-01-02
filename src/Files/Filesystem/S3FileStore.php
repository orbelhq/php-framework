<?php

declare(strict_types=1);

namespace Orbel\Files\Filesystem;

use InvalidArgumentException;
use Iterator;
use LogicException;
use Orbel\Domain\FileId;
use Orbel\Files\FileStore;
use Orbel\Files\FileStoreUnavailable;
use Orbel\Files\TemporaryFile;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Observability\Log;
use Override;

/**
 * A bucket that every server sees.
 *
 * @internal
 */
final readonly class S3FileStore implements FileStore
{
    public function __construct(private S3Bucket $bucket) {}

    #[Override]
    public function put(string $batch, FileId $id, TemporaryFile $content): void
    {
        $this->bucket->put("{$batch}/{$id->value}", $content->fromTheStart());
    }

    #[Override]
    public function read(string $batch, FileId $id): Iterator
    {
        return $this->bucket->get("{$batch}/{$id->value}");
    }

    #[Override]
    public function remove(string $batch, FileId $id): void
    {
        $this->bucket->delete("{$batch}/{$id->value}");
    }

    #[Override]
    public function list(string $batch): array
    {
        return array_map(
            static fn(string $key): FileId => new FileId(substr($key, strlen("{$batch}/"))),
            $this->bucket->keys("{$batch}/"),
        );
    }

    /** At the start, a service that is not there yet stops nothing (B47). */
    public function refuseWrongSettings(): void
    {
        try {
            $this->bucket->check();
        } catch (FileStoreUnavailable $error) {
            Log::exception($error);
        } catch (ServiceFailed $error) {
            throw new InvalidArgumentException(self::advice($error), previous: $error);
        } catch (LogicException $error) {
            throw new InvalidArgumentException(
                'S3_URL is wrong. Write an address with https, such as https://s3.eu-west-3.amazonaws.com. '
                . 'If it is a service of your network, write its machine:port in ALLOWED_PRIVATE_HOSTS (B47).',
                previous: $error,
            );
        }
    }

    private static function advice(ServiceFailed $error): string
    {
        $wrong = match (new S3Document($error->response->body ?? '')->code()) {
            'NoSuchBucket' => 'S3_BUCKET names a bucket that does not exist. Create it, or correct its name',
            // R2 gives the second one: https://developers.cloudflare.com/r2/api/error-codes/
            'InvalidAccessKeyId', 'Unauthorized' => 'S3_ACCESS_KEY_ID is not a key of this service',
            'SignatureDoesNotMatch' => 'S3_SECRET_ACCESS_KEY is not the secret part of this key',
            'AuthorizationHeaderMalformed' => 'S3_REGION is not the region of this bucket',
            'PermanentRedirect' => 'S3_URL is not the address of the region of this bucket',
            '' => 'S3_URL is not the address of S3, of R2 or of a compatible service',
            default => 'Look at the five settings S3_… and at the rights of this key',
        };

        return "{$wrong} (B47). {$error->getMessage()}";
    }
}
