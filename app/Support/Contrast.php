<?php

namespace App\Support;

/** How well text can be read on a color, from 1 to 21, as WCAG counts it. Normal text needs 4.5. */
class Contrast
{
    public static function withWhite(string $hex): float
    {
        $light = 0;
        foreach ([1 => 0.2126, 3 => 0.7152, 5 => 0.0722] as $at => $weight) {
            $part = hexdec(substr($hex, $at, 2)) / 255;
            $light += $weight * ($part <= 0.03928 ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4);
        }

        return 1.05 / ($light + 0.05);
    }
}
