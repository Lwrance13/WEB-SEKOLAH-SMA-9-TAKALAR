<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

final class DatabaseOutage
{
    // MySQL codes for a database server that is unreachable, overloaded, or rejecting the login.
    private const CODES = ['1040', '1045', '1203', '2002', '2003', '2005', '2006', '2013'];

    public static function matches(Throwable $e): bool
    {
        if (! $e instanceof QueryException && ! $e instanceof PDOException) {
            return false;
        }

        return preg_match('/SQLSTATE\[(?:HY000|08\d{3})\] \[(?:'.implode('|', self::CODES).')\]/', $e->getMessage()) === 1;
    }
}
