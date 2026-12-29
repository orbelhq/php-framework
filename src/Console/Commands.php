<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Config\Settings;
use Orbel\Container\CompositionRoot;
use Orbel\Container\Project;
use Orbel\Container\SystemClock;
use Orbel\Http\Proxies;
use Orbel\Observability\Log;
use Orbel\Persistence\DatabaseError;
use RuntimeException;
use Throwable;

/** @internal */
final readonly class Commands
{
    public function __construct(private Settings $settings, private Project $project) {}

    /**
     * @param list<string> $words
     * @return int the exit code: 0 done, 1 refused, 2 unknown word
     */
    public function run(array $words): int
    {
        try {
            Log::start($this->settings->logger());

            return $this->answer($words);
        } catch (DatabaseError $error) {
            return self::refuse($error->getPrevious()?->getMessage() ?? $error->getMessage(), 1);
        } catch (Throwable $error) {
            return self::refuse($error->getMessage(), 1);
        } finally {
            Log::stop();
        }
    }

    /** @param list<string> $words */
    private function answer(array $words): int
    {
        [$word, $first, $second] = [self::word($words, 0), self::word($words, 1), self::word($words, 2)];

        return match ($word) {
            'serve' => $this->serve(),
            'migrate' => $this->migrate(),
            'backup' => $this->backup($first),
            'restore' => $this->restore($first),
            'feature' => $this->feature($first, $second),
            default => self::refuse(
                "The program does not know \"{$word}\". It accepts: serve, migrate, backup, restore, feature (L3).",
                2,
            ),
        };
    }

    /** @param list<string> $words */
    private static function word(array $words, int $position): string
    {
        return $words[$position] ?? '';
    }

    private function migrate(): int
    {
        $say = static fn(string $file) => self::say("{$file} is applied.");
        new CompositionRoot($this->settings, $this->project)->migrations()->run($say);
        self::say('The tables are up to date.');

        return 0;
    }

    private function backup(string $folder): int
    {
        $copy = $this->backups()->save($folder);
        self::say("{$copy} is written and checked. Keep it on another machine (G9).");

        return 0;
    }

    private function restore(string $copy): int
    {
        $this->backups()->restore($copy);
        self::say('The database is back. Start the word migrate next.');

        return 0;
    }

    private function backups(): BackupCommand
    {
        return new BackupCommand(new CompositionRoot($this->settings, $this->project)->backup(), new SystemClock());
    }

    private function feature(string $name, string $state): int
    {
        $root = new CompositionRoot($this->settings, $this->project);
        $root->databaseCheck()->refuseMissingTable();
        $features = new FeatureCommand($root->transaction, $root->features(), new SystemClock());

        if ($name !== '') {
            $features->change($name, $state);
        }

        array_map(self::say(...), $features->lines());

        return 0;
    }

    /** The server takes the place of this process, so that it receives the order to stop. */
    private function serve(): never
    {
        $this->settings->check();
        Proxies::at($this->settings->trustedProxies());

        $this->checkProject();
        Log::stop();

        $kernel = dirname(__DIR__, 2);

        // Nothing stands in front of the machine of a developer, so nobody needs a notice.
        pcntl_exec(PHP_BINARY, ['run', '--config', "{$kernel}/Caddyfile", '--adapter', 'caddyfile'], [
            ...getenv(),
            'ORBEL_KERNEL' => $kernel,
            'ORBEL_PROJECT' => $this->project->root,
            'DATABASE_CONNECTIONS' => (string) $this->settings->connections(),
            'PORT' => (string) $this->settings->port(),
            'SHUTDOWN_DELAY' => $this->settings->isLocal() ? '0s' : '5s',
        ]);

        throw new RuntimeException('The server does not start. Run this command with frankenphp php-cli (L3).');
    }

    private function checkProject(): void
    {
        $root = new CompositionRoot($this->settings, $this->project);
        $root->app();
        // Its address is read now: a mistake in it would only be seen at the next version.
        $root->migrations();
        $root->databaseCheck()->refuseUnsafeServer();

        if (!$this->settings->isLocal()) {
            $root->databaseCheck()->warnAboutRights();
        }
    }

    private static function say(string $sentence): void
    {
        file_put_contents('php://output', "{$sentence}\n");
    }

    private static function refuse(string $sentence, int $code): int
    {
        file_put_contents('php://stderr', "{$sentence}\n");

        return $code;
    }
}
