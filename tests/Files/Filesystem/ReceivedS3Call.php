<?php

declare(strict_types=1);

namespace Orbel\Tests\Files\Filesystem;

/** What a small service on this machine answers in place of S3. It keeps its files in the temporary folder. */
final readonly class ReceivedS3Call
{
    private const string SIGNATURE = '#\AAWS4-HMAC-SHA256 Credential=shop/\d{8}/auto/s3/aws4_request, #';

    private const int KEYS_OF_A_PAGE = 2;

    private function __construct(private string $method, private string $bucket, private string $key) {}

    public static function ofPhp(): self
    {
        $path = explode('/', (string) parse_url(self::said('REQUEST_URI'), PHP_URL_PATH), 3);

        return new self(self::said('REQUEST_METHOD'), $path[1] ?? '', rawurldecode($path[2] ?? ''));
    }

    public function answer(): void
    {
        match (true) {
            $this->bucket === 'cut' => $this->stop(),
            $this->bucket === 'long' => print str_repeat('a', 1_048_577),
            $this->bucket === 'moved' => header('Location: /shop-files?list-type=2', response_code: 301),
            $this->bucket === 'website' => print '<html></html>',
            $this->bucket === 'endless' => print self::page(['b1/f1'], isTruncated: 'true'),
            str_starts_with($this->bucket, 'broken-') => self::refuse((int) substr($this->bucket, 7), ''),
            array_intersect_key($_GET, ['uploads' => '', 'uploadId' => '']) !== []
                => new ReceivedPart($this->bucket, $this->path($this->key))->answer(),
            $this->bucket !== 'shop-files' => self::refuse(403, $this->bucket),
            default => $this->answerFromTheBucket(),
        };
    }

    private function answerFromTheBucket(): void
    {
        match (true) {
            preg_match(self::SIGNATURE, self::said('HTTP_AUTHORIZATION')) !== 1 => self::refuse(403, 'NotSigned'),
            $this->key === '' => self::list(),
            $this->method === 'PUT' => $this->put(),
            !is_file($this->path($this->key)) => self::refuse($this->method === 'DELETE' ? 204 : 404, 'NoSuchKey'),
            $this->method === 'DELETE' => unlink($this->path($this->key)),
            default => readfile($this->path($this->key)),
        };
    }

    private function stop(): void
    {
        header('Content-Length: 100');
        echo 'a';
    }

    private static function refuse(int $status, string $code): void
    {
        http_response_code($status);
        echo $code === '' ? 'This is not XML' : "<Error><Code>{$code}</Code></Error>";
    }

    private function put(): void
    {
        $content = (string) file_get_contents('php://input');

        if (hash('sha256', $content) === self::said('HTTP_X_AMZ_CONTENT_SHA256')) {
            file_put_contents($this->path($this->key), $content);
        } else {
            self::refuse(400, 'XAmzContentSHA256Mismatch');
        }
    }

    private static function list(): void
    {
        [$prefix, $after] = array_map(
            static fn(string $name): string => is_string($_GET[$name] ?? null) ? $_GET[$name] : '',
            ['prefix', 'start-after'],
        );
        $names = array_diff((array) scandir(self::folder()), ['.', '..']);
        $found = array_filter(
            array_map(rawurldecode(...), $names),
            static fn(string $key): bool => str_starts_with($key, $prefix) && strcmp($key, $after) > 0,
        );
        $page = array_slice($found, 0, self::KEYS_OF_A_PAGE);
        $isTruncated = count($found) > count($page) ? 'true' : 'false';

        echo self::page($page, $isTruncated);
    }

    /** @param array<string> $keys */
    private static function page(array $keys, string $isTruncated): string
    {
        $contents = array_map(static fn(string $key): string => "<Contents><Key>{$key}</Key></Contents>", $keys);

        return '<ListBucketResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/">'
            . "<IsTruncated>{$isTruncated}</IsTruncated>" . implode('', $contents) . '</ListBucketResult>';
    }

    private function path(string $key): string
    {
        return self::folder() . '/' . rawurlencode($key);
    }

    /** Two services share nothing. */
    public static function folderOf(string $port): string
    {
        return sys_get_temp_dir() . "/s3-{$port}";
    }

    private static function folder(): string
    {
        $folder = self::folderOf(self::said('SERVER_PORT'));

        if (!is_dir($folder)) {
            mkdir($folder);
        }

        return $folder;
    }

    private static function said(string $name): string
    {
        $value = $_SERVER[$name] ?? '';

        return is_string($value) ? $value : '';
    }
}
