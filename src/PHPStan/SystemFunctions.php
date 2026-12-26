<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

/**
 * The functions of PHP that reach a file, a server, a process or a setting.
 */
final class SystemFunctions
{
    /** The families of functions that reach something else. */
    private const string FAMILIES = '/^(curl|posix|pcntl|mysqli|pg|sqlite|sqlsrv|oci|odbc|db2|dba|ibase|fbird|cubrid'
        . '|ldap|imap|ftp|socket|stream|proc|apcu|opcache|session|shm|sem|msg|dns|file|ini|output|ob)_/i';

    /** The other ones. */
    private const string REACHING = '/^(f(open|close|read|write|puts|gets|getc|getcsv|putcsv|passthru|scanf|sockopen)'
        . '|pfsockopen|file|hash\w*_file|hash_update_stream|gz(open|file)|read(file|gzfile|dir|link)|unlink|mkdir|rmdir'
        . '|rename|copy|link|symlink|tmpfile|tempnam|touch|ch(mod|own|grp|dir|root)|scandir|opendir|dir|glob'
        . '|parse_ini_file|is_(file|dir|link|readable|writable)|exec|shell_exec|system|passthru|popen|mail|checkdnsrr'
        . '|getmxrr|gethost\w+|getenv|putenv|header\w*|setcookie|setrawcookie|http_response_code|error_log|syslog'
        . '|openlog|u?sleep)\z/i';

    public static function has(string $name): bool
    {
        return preg_match(self::FAMILIES, $name) === 1 || preg_match(self::REACHING, $name) === 1;
    }
}
