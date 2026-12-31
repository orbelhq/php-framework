<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Throwable;

/** @internal */
final readonly class BackupFiles
{
    /** @param ?BackupStore $store null when the copies stay on this server */
    public function __construct(
        private Backup $backup,
        private BackupFolder $folder,
        private ClockInterface $clock,
        private ?BackupStore $store = null,
    ) {}

    /** @return string the file of the copy */
    public function save(): string
    {
        $name = "app-{$this->clock->now()->format('Ymd-His')}.{$this->backup->extension()}";

        return $this->folder->add($name, function (string $file): void {
            $this->backup->save($file);
            $this->backup->check($file);
        });
    }

    public function sendsCopies(): bool
    {
        return $this->store !== null;
    }

    /** @return bool false when the other place already has it, or when there is no other place */
    public function sendWhenMissing(string $name): bool
    {
        if ($this->store === null || in_array($name, $this->store->names(), true)) {
            return false;
        }

        $this->send($this->folder->file($name));

        return true;
    }

    public function send(string $copy): void
    {
        try {
            $this->store?->put($copy);
        } catch (Throwable $error) {
            throw new RuntimeException(
                "{$copy} is written and checked, but it is not on S3. {$error->getMessage()} (G5)",
                previous: $error,
            );
        }
    }

    /** @return list<string> the copies of this kind of database, the last one first */
    public function names(): array
    {
        $here = $this->copiesAmong($this->folder->names());

        try {
            return $this->copiesAmong([...$here, ...$this->store?->names() ?? []]);
        } catch (Throwable $error) {
            throw new RuntimeException(
                "The copies of S3 cannot be shown. {$error->getMessage()} "
                . "{$this->folder->path} has " . ($here === [] ? 'none' : implode(', ', $here)) . ' (G6).',
                previous: $error,
            );
        }
    }

    /**
     * @param list<string> $names
     * @return list<string>
     */
    private function copiesAmong(array $names): array
    {
        $copies = array_unique(array_filter($names, $this->isCopy(...)));
        rsort($copies);

        return $copies;
    }

    public function restore(string $name): void
    {
        $this->backup->restore($this->checked($name));
    }

    /** @return string the file of a copy that is whole */
    private function checked(string $name): string
    {
        if (!$this->isCopy($name)) {
            throw $this->unknown($name);
        }

        if (!$this->folder->has($name)) {
            return $this->download($name);
        }

        $copy = $this->folder->file($name);
        $this->backup->check($copy);

        return $copy;
    }

    /** @return string the file of the folder where the copy now is */
    private function download(string $name): string
    {
        if ($this->store === null || !in_array($name, $this->store->names(), true)) {
            throw $this->unknown($name);
        }

        $pieces = $this->store->read($name);

        return $this->folder->add($name, function (string $file) use ($pieces): void {
            CopyPieces::write($pieces, $file);
            $this->backup->check($file);
        });
    }

    private function isCopy(string $name): bool
    {
        return basename($name) === $name && str_ends_with($name, ".{$this->backup->extension()}");
    }

    private function unknown(string $name): InvalidArgumentException
    {
        $places = $this->store === null ? "{$this->folder->path} has" : "{$this->folder->path} and S3 have";

        return new InvalidArgumentException(
            "{$places} no copy \"{$name}\". The word restore alone shows those that are there (G6).",
        );
    }
}
