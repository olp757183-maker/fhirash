<?php

namespace App\Support;

class Digits
{
    private const ARABIC_EASTERN = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    private const PERSIAN        = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    private const LATIN          = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    /** Normalize Eastern Arabic / Persian digits to Latin ASCII digits and trim. */
    public static function normalize(?string $value): string
    {
        $s = trim((string) $value);
        if ($s === '') {
            return '';
        }
        $s = str_replace(self::ARABIC_EASTERN, self::LATIN, $s);
        return str_replace(self::PERSIAN, self::LATIN, $s);
    }
}
