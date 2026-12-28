<?php

namespace App\Support;

use InvalidArgumentException;

class Isbn
{
    /** Strip whitespace and hyphens, convert Arabic digits, and uppercase X. */
    public static function clean(?string $raw): string
    {
        $norm = Digits::normalize($raw);
        return strtoupper((string) preg_replace('/[\s-]+/u', '', $norm));
    }

    /** Check whether a cleaned 10-char string is a valid ISBN-10. */
    public static function isValid10(string $clean): bool
    {
        if (! preg_match('/^\d{9}[\dX]$/', $clean)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $val = $clean[$i] === 'X' ? 10 : (int) $clean[$i];
            $sum += $val * (10 - $i);
        }
        return $sum % 11 === 0;
    }

    /** Check whether a cleaned 13-char string is a valid ISBN-13 (978 or 979). */
    public static function isValid13(string $clean): bool
    {
        if (! preg_match('/^(978|979)\d{10}$/', $clean)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 13; $i++) {
            $sum += (int) $clean[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        return $sum % 10 === 0;
    }

    /** Convert a valid 10-char ISBN-10 into its 13-digit ISBN-13 form. */
    public static function to13(string $isbn10): string
    {
        $core = '978' . substr($isbn10, 0, 9);
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $core[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        $check = (10 - ($sum % 10)) % 10;
        return $core . $check;
    }

    /**
     * Normalize an optional ISBN input to unified 13-digit ISBN-13.
     *
     * @throws InvalidArgumentException when non-empty and invalid.
     */
    public static function normalize(?string $raw): ?string
    {
        $clean = self::clean($raw);
        if ($clean === '') {
            return null;
        }
        $len = strlen($clean);
        if ($len !== 10 && $len !== 13) {
            throw new InvalidArgumentException('يجب أن يتكون رقم ISBN من 10 أو 13 خانة (بعد إزالة الشرطات والمسافات).');
        }
        if ($len === 10) {
            if (! self::isValid10($clean)) {
                throw new InvalidArgumentException('رقم التحقق في ISBN-10 غير صحيح.');
            }
            return self::to13($clean);
        }
        if (! preg_match('/^(978|979)/', $clean)) {
            throw new InvalidArgumentException('رقم ISBN-13 يجب أن يبدأ بـ 978 أو 979.');
        }
        if (! self::isValid13($clean)) {
            throw new InvalidArgumentException('رقم التحقق في ISBN-13 غير صحيح.');
        }
        return $clean;
    }

    /** Try normalizing for search queries; returns null if not a valid ISBN. */
    public static function tryNormalize(?string $raw): ?string
    {
        try {
            return self::normalize($raw);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
