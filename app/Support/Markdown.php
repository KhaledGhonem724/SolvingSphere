<?php

namespace App\Support;

use Illuminate\Support\Str;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/** Turns what people write into safe HTML: their own HTML is shown as text and unsafe links are dropped. */
class Markdown
{
    private static ?GithubFlavoredMarkdownConverter $converter = null;

    public static function html(?string $text): string
    {
        self::$converter ??= new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            // People expect a new line where they pressed Enter
            'renderer' => ['soft_break' => "<br>\n"],
        ]);

        return (string) self::$converter->convert(mb_scrub($text ?? '', 'UTF-8'));
    }

    /** The first words, without any formatting. */
    public static function excerpt(string $text, int $length = 200): string
    {
        $plain = html_entity_decode(strip_tags(self::html(mb_substr($text, 0, 2000))), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::limit(Str::squish($plain), $length);
    }
}
