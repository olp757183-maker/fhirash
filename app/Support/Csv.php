<?php

namespace App\Support;

class Csv
{
    /** Neutralize spreadsheet formula injection (=, +, -, @, tab, CR) on string cells. */
    public static function sanitizeCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        if (! is_int($value) && ! is_float($value) && preg_match('/^[\x00-\x20]*[=+\-@\t\r]/u', $str)) {
            return "'" . $str;
        }

        return $str;
    }

    public static function encodeRow(array $values): string
    {
        return implode(',', array_map(function ($v) {
            $safe = self::sanitizeCell($v);
            return '"' . str_replace('"', '""', $safe) . '"';
        }, $values)) . "\n";
    }
}
