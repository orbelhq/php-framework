<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

/**
 * The classes and the functions that reach a database: those of the core, of PHP and of the libraries.
 */
final class Storage
{
    private const string CORE = '/^Orbel\\\\(?:Database|Doctrine)\\\\/i';

    private const string PHP = '/^(?:PDO\w*|Pdo\\\\\w+|mysqli(?:_(?:driver|result|sql_exception|stmt|warning))?'
        . '|SQLite3\w*|(?:Dba|MongoDB|Odbc|PgSql)\\\\.+)\z/i';

    /** The mapping of Doctrine, and the names of its types, only describe a class. */
    private const string LIBRARIES = '/^(?:Aura\\\\Sql|Cake\\\\(?:Database|ORM)|ClickHouseDB|Cycle\\\\(?:Database|ORM)'
        . '|Dibi|Doctrine\\\\(?:DBAL(?!\\\\Types\\\\Types\z)|(?:ODM\\\\\w+|ORM)(?!\\\\Mapping\\\\)|Persistence)'
        . '|Envms\\\\FluentPDO|Illuminate\\\\Database|Laminas\\\\Db|Medoo|Nette\\\\Database|Opis\\\\Database'
        . '|ParagonIE\\\\EasyDB|Phinx|Propel\\\\Runtime|RedBeanPHP'
        . '|Yiisoft\\\\(?:ActiveRecord|Db)|yii\\\\(?:db|mongodb))\\\\/i';

    /** What a class of the project gives to a service or to an adapter, by its type. */
    private const string HANDLES = '/^Orbel\\\\(?:Database\\\\Database|Doctrine\\\\Entities)\z/i';

    /** The names of the module that open nothing: what an implementation, or the one who starts the API, writes. */
    private const string SPOKEN = '/^Orbel\\\\Database\\\\(?:DatabaseException|DatabaseUrl|Prunable)\z/i';

    private const string FUNCTIONS = '/^(?:cubrid|db2|dba|fbird|ibase|mysqli|oci|odbc|pg|sqlite|sqlsrv)_\w+\(\)\z/i';

    /**
     * Whether the name is one of the storage: a class, or a function followed by `()`.
     */
    public static function has(string $name): bool
    {
        $patterns = [self::CORE, self::PHP, self::LIBRARIES, self::FUNCTIONS];

        return array_any($patterns, static fn(string $pattern): bool => preg_match($pattern, $name) === 1);
    }

    /**
     * Whether a value of the class reaches the tables.
     */
    public static function gives(string $class): bool
    {
        return self::has($class) && preg_match(self::SPOKEN, $class) !== 1;
    }

    public static function isHandle(string $class): bool
    {
        return preg_match(self::HANDLES, $class) === 1;
    }
}
