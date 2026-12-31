<?php

declare(strict_types=1);

namespace Orbel\Files\Filesystem;

use CurlHandle;
use CurlMultiHandle;
use Generator;
use Orbel\Files\FileStoreUnavailable;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\ServiceFailed;

/**
 * One call to S3. Its answer comes in pieces, so that a large file is never whole in memory.
 *
 * @internal
 */
final class S3Transfer
{
    private const int MOST_BYTES_OF_A_DOCUMENT = 1_048_576;

    private const int FIRST_STATUS_OF_A_FAILURE = 300;

    private const int STATUS_OF_TOO_MANY_CALLS = 429;

    private const int FIRST_STATUS_OF_AN_OUTAGE = 500;

    private readonly CurlMultiHandle $calls;

    private string $received = '';

    private string $tag = '';

    private bool $isOver = false;

    /** @throws FileStoreUnavailable|ServiceFailed at once, before the first piece */
    public function __construct(private readonly CurlHandle $curl, private readonly int $secondsOfSilence)
    {
        curl_setopt($curl, CURLOPT_WRITEFUNCTION, fn(CurlHandle $curl, string $piece): int => $this->receive($piece));
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, fn(CurlHandle $curl, string $line): int => $this->readTag($line));
        $this->calls = curl_multi_init();
        curl_multi_add_handle($this->calls, $curl);
        $this->waitForMore();
        $this->refuseFailure(curl_getinfo($curl, CURLINFO_RESPONSE_CODE));
    }

    /** @return Generator<string> */
    public function pieces(): Generator
    {
        while ($this->received !== '') {
            $piece = $this->received;
            $this->received = '';

            yield $piece;

            $this->waitForMore();
        }
    }

    /** @return string the whole answer, which is not a file */
    public function document(): string
    {
        $document = '';

        foreach ($this->pieces() as $piece) {
            $document .= $piece;

            if (strlen($document) > self::MOST_BYTES_OF_A_DOCUMENT) {
                throw new ServiceFailed('S3 answered more than 1 MB where it lists the files or says what is wrong.');
            }
        }

        return $document;
    }

    /** S3 has nothing to say when it stored or erased a file: a page comes from another machine. */
    public function finish(): void
    {
        if ($this->document() !== '') {
            throw new ServiceFailed('S3 answered a page where it says nothing.');
        }
    }

    /** @return string the ETag that S3 gives to the file, or to its part, once it is stored */
    public function tag(): string
    {
        $this->finish();

        return $this->tag !== '' ? $this->tag : throw new ServiceFailed('S3 gave no ETag to a part of a file.');
    }

    private function readTag(string $line): int
    {
        $name = 'etag:';

        if (str_starts_with(strtolower($line), $name)) {
            $this->tag = trim(substr($line, strlen($name)));
        }

        return strlen($line);
    }

    private function receive(string $piece): int
    {
        $this->received .= $piece;

        return strlen($piece);
    }

    private function waitForMore(): void
    {
        $silence = new Silence($this->bytes(), hrtime(true), $this->secondsOfSilence);

        while ($this->received === '' && !$this->isOver) {
            $this->waitOnce($silence);
        }

        // Without this call, `curl_errno()` does not know how the call ended.
        curl_multi_info_read($this->calls);
        $error = curl_errno($this->curl);

        if ($error !== CURLE_OK) {
            throw new FileStoreUnavailable('The call to S3 failed: ' . curl_strerror($error) . '.');
        }
    }

    private function waitOnce(Silence $silence): void
    {
        curl_multi_exec($this->calls, $running);
        $this->isOver = $running === 0;

        if ($this->received !== '' || $this->isOver) {
            return;
        }

        $silence->refuseWhenTooLong($this->bytes(), hrtime(true));
        curl_multi_select($this->calls);
    }

    /** @return int sent and received */
    private function bytes(): int
    {
        return curl_getinfo($this->curl, CURLINFO_SIZE_UPLOAD_T)
            + curl_getinfo($this->curl, CURLINFO_HEADER_SIZE)
            + curl_getinfo($this->curl, CURLINFO_SIZE_DOWNLOAD_T);
    }

    private function refuseFailure(int $status): void
    {
        if ($status < self::FIRST_STATUS_OF_A_FAILURE) {
            return;
        }

        $document = $this->document();
        $says = "S3 answered {$status} " . new S3Document($document)->code() . '.';

        throw $status >= self::FIRST_STATUS_OF_AN_OUTAGE || $status === self::STATUS_OF_TOO_MANY_CALLS
            ? new FileStoreUnavailable($says)
            : new ServiceFailed($says, new HttpResponse($status, $document));
    }
}
