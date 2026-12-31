<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use Orbel\Files\LostFiles;
use Orbel\Files\StoredFiles;
use Orbel\Files\TemporaryFile;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\AccountSite;
use Orbel\Tests\WitnessSite;

/** The witness that stores files. */
final readonly class DocumentSite
{
    public const string PDF = '%PDF-1.7';

    private WitnessSite $site;

    private string $token;

    /** @param array<string, string> $settings */
    public function __construct(public TestDatabase $base, array $settings = [])
    {
        $this->site = new WitnessSite('files', $base, $settings);
        $this->token = AccountSite::token($this->site->call('POST /v1/sessions', '{"userId":"ada"}'));
    }

    /** @param array<string, string> $headers */
    public function upload(string $request, string $form, array $headers = []): OutgoingResponse
    {
        $boundary = self::boundary($form);

        return $this->call(
            $request,
            $form,
            ['content-type' => "multipart/form-data; boundary={$boundary}", ...$headers],
        );
    }

    /** @param array<string, string> $headers */
    public function call(string $request, string $body, array $headers = []): OutgoingResponse
    {
        return $this->site->call($request, $body, ['authorization' => "Bearer {$this->token}", ...$headers]);
    }

    /** As the worker does it each minute. */
    public function clean(): void
    {
        new LostFiles($this->files())->removeBatch($this->base->transaction);
    }

    public function files(): StoredFiles
    {
        return new StoredFiles($this->base->transaction, $this->site->fileStore);
    }

    /** @return string the address of the document */
    public function createDocument(string $content = self::PDF): string
    {
        $created = $this->upload('POST /v1/documents', self::form($content));

        return $created->headers['Location'] ?? $created->content;
    }

    public static function form(string $content, string $outcome = 'done', string $type = 'application/pdf'): string
    {
        return "--b\r\nContent-Disposition: form-data; name=\"outcome\"\r\n\r\n{$outcome}\r\n"
            . "--b\r\nContent-Disposition: form-data; name=\"file\"; filename=\"bill.pdf\"\r\n"
            . "Content-Type: {$type}\r\n\r\n{$content}\r\n--b--";
    }

    /** The first line of a form says it, after two hyphens. */
    private static function boundary(string $form): string
    {
        return substr((string) strtok($form, "-\r"), 0, 70);
    }

    /** @return list<string> what the disk holds */
    public function contents(): array
    {
        $contents = array_map(
            static fn(TemporaryFile $file): string => (string) stream_get_contents($file->stream, offset: 0),
            array_merge(...array_values($this->site->fileStore->files)),
        );
        sort($contents);

        return $contents;
    }

    /** @return list<string> the state of each file that the database knows */
    public function states(): array
    {
        return self::texts($this->base, 'SELECT state AS value FROM stored_files ORDER BY state');
    }

    /** @return list<string> the actions whose files are not sorted yet */
    public function batches(): array
    {
        return self::texts($this->base, 'SELECT id AS value FROM file_batches');
    }

    /** @return list<string> */
    private static function texts(TestDatabase $base, string $sql): array
    {
        $rows = $base->readSide->rows(Statement::of($sql, []));

        return array_map(static fn(Row $row): string => $row->text('value'), $rows);
    }
}
