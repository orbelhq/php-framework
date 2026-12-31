<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Filesystem;

/** What the small service answers about a file in several parts. Some buckets fail in their own way. */
final readonly class ReceivedPart
{
    private const string ID = 'a/b=c';

    public function __construct(private string $bucket, private string $file) {}

    public function answer(): void
    {
        $number = $_GET['partNumber'] ?? null;

        match (true) {
            isset($_GET['uploads']) => $this->start(),
            ($_GET['uploadId'] ?? '') !== self::ID => http_response_code(404),
            is_string($number) => $this->put((int) $number),
            ($_SERVER['REQUEST_METHOD'] ?? '') === 'DELETE' => $this->abort(),
            default => $this->join(),
        };
    }

    private function start(): void
    {
        if (($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/octet-stream') {
            http_response_code(400);

            return;
        }

        if (!is_dir($this->folder())) {
            mkdir($this->folder(), recursive: true);
        }

        echo '<InitiateMultipartUploadResult><UploadId>' . self::ID . '</UploadId></InitiateMultipartUploadResult>';
    }

    private function put(int $number): void
    {
        $content = (string) file_get_contents('php://input');

        if ($number === 2 && in_array($this->bucket, ['loses-part-2', 'keeps-parts'], true)) {
            http_response_code(503);
        } elseif (hash('sha256', $content) !== ($_SERVER['HTTP_X_AMZ_CONTENT_SHA256'] ?? '')) {
            http_response_code(400);
        } else {
            file_put_contents("{$this->folder()}/{$number}", $content);
            header($this->bucket === 'forgets-tags' ? 'X-Tag: none' : 'ETag: ' . self::tagOf($content));
        }
    }

    private function abort(): void
    {
        http_response_code($this->bucket === 'keeps-parts' ? 500 : 204);

        if ($this->bucket !== 'keeps-parts') {
            array_map(unlink(...), $this->parts());
        }
    }

    private function join(): void
    {
        if ($this->bucket === 'joins-slowly') {
            sleep(2);
        }

        // S3 writes spaces while it joins the parts.
        echo '  ';
        $asked = simplexml_load_string((string) file_get_contents('php://input'));
        $parts = [];

        foreach ($asked->Part ?? [] as $part) {
            $content = (string) file_get_contents("{$this->folder()}/{$part->PartNumber}");
            $parts[] = self::tagOf($content) === (string) $part->ETag ? $content : '';
        }

        if ($this->bucket === 'joins-nothing') {
            echo '<?xml version="1.0"?><Error><Code>InternalError</Code></Error>';
        } else {
            file_put_contents($this->file, implode('', $parts));
            array_map(unlink(...), $this->parts());
            echo '<?xml version="1.0"?><CompleteMultipartUploadResult/>';
        }
    }

    /** The `&` must be written in another way in XML. */
    private static function tagOf(string $content): string
    {
        return '"&' . hash('xxh128', $content) . '"';
    }

    /** @return list<string> */
    private function parts(): array
    {
        return array_values(array_filter((array) glob("{$this->folder()}/*"), is_string(...)));
    }

    private function folder(): string
    {
        return dirname($this->file) . '-parts';
    }
}
