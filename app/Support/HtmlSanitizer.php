<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Makes scraped problem HTML safe to render.
 *
 * The output is rebuilt from scratch: only allowlisted tags and attributes are
 * written, and every piece of text is escaped, so unknown markup cannot survive.
 */
class HtmlSanitizer
{
    /** Allowed tags and the attributes each may keep. */
    private const TAGS = [
        'p' => [], 'br' => [], 'hr' => [], 'div' => [], 'span' => [],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'b' => [], 'strong' => [], 'i' => [], 'em' => [], 'u' => [], 's' => [], 'sub' => [], 'sup' => [],
        'pre' => [], 'code' => [], 'blockquote' => [], 'ul' => [], 'ol' => [], 'li' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [],
        'td' => ['colspan', 'rowspan'], 'th' => ['colspan', 'rowspan'],
        'a' => ['href'], 'img' => ['src', 'alt', 'width', 'height'],
    ];

    private const VOID = ['br', 'hr', 'img'];

    /** Dropped together with everything inside them. Other unknown tags keep their text. */
    private const DROP = [
        'script', 'style', 'svg', 'math', 'iframe', 'object', 'embed', 'noscript', 'template',
        'form', 'input', 'button', 'textarea', 'select', 'head', 'title',
    ];

    public function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // libxml treats "<" before a non-letter ("1 <= N") as broken markup and drops text.
        $html = preg_replace('/<(?![a-z\/!?])/i', '&lt;', mb_scrub($html, 'UTF-8'));

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body><div>'.$html.'</div></body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $document->getElementsByTagName('body')->item(0);
        $output = '';

        // The wrapper div is ours; stray closing tags can push content next to it.
        foreach ($body?->childNodes ?? [] as $index => $node) {
            $output .= $index === 0 ? $this->children($node) : $this->render($node);
        }

        return $output;
    }

    private function children(DOMNode $node): string
    {
        $output = '';
        foreach ($node->childNodes as $child) {
            $output .= $this->render($child);
        }

        return $output;
    }

    private function render(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return htmlspecialchars($node->data, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $tag = strtolower($node->nodeName);

        if (in_array($tag, self::DROP, true)) {
            return '';
        }

        if (! isset(self::TAGS[$tag])) {
            return $this->children($node);
        }

        $attributes = '';
        foreach (self::TAGS[$tag] as $name) {
            $value = trim($node->getAttribute($name));
            if ($value !== '' && $this->allowed($name, $value)) {
                $attributes .= " $name=\"".htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
            }
        }

        if (in_array($tag, self::VOID, true)) {
            return "<$tag$attributes>";
        }

        return "<$tag$attributes>".$this->children($node)."</$tag>";
    }

    private function allowed(string $name, string $value): bool
    {
        return match ($name) {
            // Drawings inside an image cannot run anything
            'src' => preg_match('#^(?:https?://|data:image/svg\+xml;base64,[a-z0-9+/=]+$)#iD', $value) === 1,
            'href' => preg_match('#^https?://#i', $value) === 1,
            'alt' => true,
            default => ctype_digit($value),
        };
    }
}
