<?php

namespace App\Support;

class TextOverlap
{
    private const WORDS = 5;

    /** Share (0 to 1) of five-word phrases in $text that also appear in $source. */
    public static function share(string $text, string $source): float
    {
        $phrases = self::phrases($text);

        return $phrases === [] ? 0.0 : count(array_intersect_key($phrases, self::phrases($source))) / count($phrases);
    }

    /** @return array<string, true> */
    private static function phrases(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $match);
        $phrases = [];
        for ($i = 0; $i + self::WORDS <= count($match[0]); $i++) {
            $phrases[implode(' ', array_slice($match[0], $i, self::WORDS))] = true;
        }

        return $phrases;
    }
}
