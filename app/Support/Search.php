<?php

namespace App\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

class Search
{
    /** Escape SQL LIKE wildcards (%, _) and backslash (\). */
    public static function escapeLike(?string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $value);
    }

    /** Build a LIKE ? ESCAPE clause compatible with SQLite, MySQL, MariaDB, and Postgres. */
    public static function likeSql(string $wrappedColumn, ?ConnectionInterface $connection = null): string
    {
        $driver = ($connection ?? DB::connection())->getDriverName();
        $esc = in_array($driver, ['mysql', 'mariadb'], true) ? "'\\\\'" : "'\\'";

        return $wrappedColumn . ' LIKE ? ESCAPE ' . $esc;
    }

    public static function whereLike($query, string $column, string $term, string $boolean = 'and')
    {
        $wrapped = $query->getQuery()->getGrammar()->wrap($column);
        $pattern = '%' . self::escapeLike($term) . '%';

        return $query->whereRaw(self::likeSql($wrapped, $query->getConnection()), [$pattern], $boolean);
    }

    public static function orWhereLike($query, string $column, string $term)
    {
        return self::whereLike($query, $column, $term, 'or');
    }
}
