<?php

declare(strict_types=1);

namespace Orbel\Console;

use Closure;
use InvalidArgumentException;
use LogicException;
use Orbel\Config\CoreSettings;
use Orbel\Console\Process\FreePort;
use Orbel\Observability\Log;
use Orbel\Persistence\Connection\DatabaseCheck;
use Orbel\Security\Session\ChosenSessionStore;
use Override;
use RuntimeException;

/** @internal */
final readonly class ServeCommand implements Command
{
    /**
     * @param string $folder the only one that the server reads
     * @param Closure(): WorkerCommand $worker
     */
    public function __construct(
        private CoreSettings $settings,
        private DatabaseCheck $database,
        private string $folder,
        private ?ChosenSessionStore $sessionStore,
        private Closure $worker,
    ) {}

    #[Override]
    public function run(array $words, Closure $say): void
    {
        if (!in_array($words, [[], ['--with-worker']], true)) {
            throw new InvalidArgumentException('Write serve, or serve --with-worker (F21).');
        }

        $this->refuseMissingFile();
        FreePort::check("0.0.0.0:{$this->settings->port()}", 'PORT');
        FreePort::check($this->settings->metricsAddress(), 'METRICS_PORT or METRICS_HOST');
        $this->database->tolerateSilence($this->checkDatabase(...));
        $this->database->refuseUnsupportedCopy();
        // The server takes the place of this process, and would keep its connections to MySQL open.
        $this->database->close();

        $words === [] ? $this->serve() : ($this->worker)()->runWithServer($this->serve(...));
    }

    /** The server takes the place of this process, so that it receives the order to stop. */
    private function serve(): never
    {
        Log::stop();

        if (str_starts_with(basename(PHP_BINARY), 'frankenphp')) {
            $this->becomeServer();
        }

        throw new RuntimeException('The server does not start. Run this command with frankenphp php-cli (L3).');
    }

    /** It only comes back when the system refuses. */
    private function becomeServer(): void
    {
        // Nothing stands in front of the machine of a developer, so nobody needs a notice.
        pcntl_exec(PHP_BINARY, ['run', '--config', dirname(__DIR__, 2) . '/Caddyfile', '--adapter', 'caddyfile'], [
            // A silent name server would keep a request 20 seconds: the system asks it twice, for 5 seconds each time.
            'RES_OPTIONS' => 'timeout:1 attempts:1',
            // Without it, glibc keeps the 19 MB of each password for its thread, and 16 threads fill 256 MB (M10).
            'MALLOC_MMAP_THRESHOLD_' => '131072',
            ...getenv(),
            // The Caddyfile alone gives another name, so that no setting opens the metrics to the callers of the API.
            'THREAD' => 'api',
            'PUBLIC_FOLDER' => $this->folder,
            'DATABASE_CONNECTIONS' => (string) $this->settings->connections(),
            'PORT' => (string) $this->settings->port(),
            'METRICS_HOST' => $this->settings->metricsHost(),
            'METRICS_ADDRESS' => $this->settings->metricsAddress(),
            'METRICS_PORT' => (string) $this->settings->metricsPort(),
            'SHUTDOWN_DELAY' => $this->settings->isLocal() ? '0s' : '5s',
        ]);
    }

    private function checkDatabase(): void
    {
        $this->database->refuseUnsafeServer();

        if (!$this->settings->isLocal()) {
            $this->database->warnAboutRights();
        }

        if (!$this->database->hasPendingMigrations()) {
            $this->sessionStore?->refuseChange();
        }
    }

    private function refuseMissingFile(): void
    {
        if (!is_file("{$this->folder}/index.php")) {
            throw new LogicException(<<<TEXT
                {$this->folder}/index.php does not exist. Create it with these lines:

                <?php

                declare(strict_types=1);

                use Orbel\\Orbel;

                require dirname(__DIR__) . '/vendor/autoload.php';

                Orbel::serve(dirname(__DIR__));
                TEXT);
        }
    }
}
