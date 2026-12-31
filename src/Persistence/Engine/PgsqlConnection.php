<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Orbel\Persistence\Statement\Statement;
use Override;
use PgSql\Connection as Link;
use PgSql\Result as Answer;
use SensitiveParameter;

/**
 * PDO waits for a frozen PostgreSQL without an end. This one stops listening at its limit, and cuts.
 *
 * @internal
 */
final readonly class PgsqlConnection implements OpenConnection
{
    private function __construct(private Link $link, private PgsqlAnswers $answers) {}

    /**
     * @param array<string, string> $options as the documentation of libpq names them
     * @param int $seconds how long it listens to a statement
     */
    public static function open(#[SensitiveParameter] array $options, int $seconds): self
    {
        $quoted = static fn(string $name, string $value): string => "{$name}='" . addcslashes($value, "\\'") . "'";
        $link = self::connect(implode(' ', array_map($quoted, array_keys($options), $options)));

        return new self($link, new PgsqlAnswers($link, $seconds));
    }

    /** PHP keeps the last connection that it opened, so losing this object would not close it. */
    public function __destruct()
    {
        pg_close($this->link);
    }

    #[Override]
    public function run(string $sql): void
    {
        PgsqlWarnings::refuse(fn(): Answer => $this->answers->read(pg_send_query($this->link, $sql)));
    }

    #[Override]
    public function query(Statement $statement): Result
    {
        $sql = $statement->withNumberedPlaces();
        $values = array_map(self::written(...), $statement->values);
        $send = fn(): bool|int => pg_send_query_params($this->link, $sql, $values);

        return PgsqlRows::of(PgsqlWarnings::refuse(fn(): Answer => $this->answers->read($send())));
    }

    #[Override]
    public function stopWaiting(): void
    {
        $this->answers->abandon();
    }

    private static function connect(#[SensitiveParameter] string $address): Link
    {
        $link = PgsqlWarnings::refuse(static fn(): Link|false => pg_connect($address, PGSQL_CONNECT_FORCE_NEW));

        return $link === false ? throw new SqlError(SqlError::CONNECTION_FAILURE, 'It did not open.') : $link;
    }

    private static function written(bool|int|string|null $value): int|string|null
    {
        return match ($value) {
            true => 't',
            false => 'f',
            default => $value,
        };
    }
}
