<?php

namespace App\Support;

/**
 * Local offline Code 128-B SVG barcode generator (ISO/IEC 15417).
 * No external service or extension required.
 */
class Code128
{
    /** Module widths (bar, space, bar, space, bar, space) for codes 0..106. */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    /** Encode $text into Code 128-B symbol indices (Start B + data + check + Stop). */
    public static function encode(string $text): array
    {
        $codes = [104]; // Start B
        $checksum = 104;
        $len = strlen($text);
        $pos = 1;
        for ($i = 0; $i < $len; $i++) {
            $ord = ord($text[$i]);
            if ($ord < 32 || $ord > 126) {
                $ord = 63; // '?' fallback for non-ASCII
            }
            $val = $ord - 32;
            $codes[] = $val;
            $checksum += $val * $pos;
            $pos++;
        }
        $codes[] = $checksum % 103;
        $codes[] = 106; // Stop
        return $codes;
    }

    /** Render an offline scannable Code 128 SVG element for $text. */
    public static function svg(string $text, int $height = 44, int $moduleWidth = 2): string
    {
        $codes = self::encode($text);
        $quiet = 10 * $moduleWidth;
        $x = $quiet;
        $rects = '';

        foreach ($codes as $code) {
            $pattern = self::PATTERNS[$code];
            $pLen = strlen($pattern);
            for ($i = 0; $i < $pLen; $i++) {
                $w = ((int) $pattern[$i]) * $moduleWidth;
                if ($i % 2 === 0) { // bar
                    $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="' . $height . '" fill="#000"/>';
                }
                $x += $w;
            }
        }

        $totalWidth = $x + $quiet;
        $safeLabel = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totalWidth . ' ' . $height
            . '" width="100%" height="' . $height . '" preserveAspectRatio="xMidYMid meet"'
            . ' style="max-width:' . $totalWidth . 'px;background:#fff;display:block;margin:auto"'
            . ' role="img" aria-label="باركود ' . $safeLabel . '">'
            . '<rect x="0" y="0" width="' . $totalWidth . '" height="' . $height . '" fill="#fff"/>'
            . $rects . '</svg>';
    }
}
