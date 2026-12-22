<?php

declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Formatted text typed in a small editor (bold, lists, colours, alignment), cleaned before it is stored: only the tags,
 * attributes and style properties such an editor produces survive, so what one member of staff saved can be shown as
 * HTML to another. Anything else loses its wrapper; what can run or load something is removed with its content.
 */
final class RichText
{
    private const TAGS = ['p', 'div', 'br', 'span', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'font', 'ul', 'ol', 'li', 'h3', 'h4', 'blockquote', 'hr', 'a'];

    private const REMOVED = [
        'script', 'style', 'iframe', 'frame', 'object', 'embed', 'applet', 'link', 'meta', 'base', 'head', 'title', 'form', 'input', 'button', 'textarea',
        'select', 'option', 'img', 'picture', 'source', 'svg', 'math', 'video', 'audio', 'canvas', 'template', 'noscript',
    ];

    private const STYLES = ['color', 'background-color', 'font-family', 'font-size', 'font-weight', 'font-style', 'text-decoration', 'text-decoration-line', 'text-align'];

    /** Null when nothing readable is left. */
    public static function clean(?string $html, int $max = 60000): ?string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return null;
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $before = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $body = $doc->getElementsByTagName('body')->item(0);
        if (! $body instanceof DOMElement) {
            return null;
        }
        self::scrub($body);

        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        $out = trim($out);
        $text = self::text($out);
        if ($text === '' && preg_match('/<(hr|li)\b/i', $out) !== 1) {
            return null;
        }

        return mb_strlen($out) > $max ? nl2br(e(mb_substr($text, 0, $max)), false) : $out;
    }

    /** The words alone, a line for each paragraph or list item. */
    public static function text(?string $html): string
    {
        $html = (string) preg_replace('#</(p|div|li|h3|h4|blockquote)>|<(br|hr)\s*/?>|(?=<(p|div|ul|ol|h3|h4|blockquote)\b)#i', "$0\n", (string) $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[ \t\x{00A0}]*\n\s*/u', "\n", $text), " \t\n\r\0\x0B\u{00A0}");
    }

    private static function scrub(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMText) {
                continue;
            }
            if (! $child instanceof DOMElement) {
                $parent->removeChild($child); // comments, processing instructions, CDATA

                continue;
            }
            $tag = strtolower($child->nodeName);
            if (in_array($tag, self::REMOVED, true)) {
                $parent->removeChild($child);

                continue;
            }
            self::scrub($child);
            if (in_array($tag, self::TAGS, true)) {
                self::attributes($child, $tag);

                continue;
            }
            while ($child->firstChild !== null) {
                $parent->insertBefore($child->firstChild, $child);
            }
            $parent->removeChild($child);
        }
    }

    private static function attributes(DOMElement $el, string $tag): void
    {
        foreach (iterator_to_array($el->attributes) as $attribute) {
            $value = trim((string) $attribute->nodeValue);
            $low = strtolower($value);
            $kept = match (strtolower($attribute->nodeName)) {
                'style' => self::style($value),
                'href' => $tag === 'a' && preg_match('#^(https?://|mailto:|tel:)[^\s"\'<>]{1,500}$#i', $value) === 1 ? $value : null,
                'dir' => in_array($low, ['rtl', 'ltr', 'auto'], true) ? $low : null,
                'align' => in_array($low, ['right', 'left', 'center', 'justify'], true) ? $low : null,
                'size' => preg_match('/^[1-7]$/', $value) === 1 ? $value : null,
                'color' => preg_match('/^(#[0-9a-f]{3,8}|[a-z]{3,20})$/i', $value) === 1 ? $value : null,
                'face' => preg_match('/^[\w ,\'"-]{1,80}$/u', $value) === 1 ? $value : null,
                default => null,
            };
            $el->removeAttributeNode($attribute);
            if ($kept !== null && $kept !== '') {
                $el->setAttribute(strtolower($attribute->nodeName), $kept);
            }
        }
    }

    private static function style(string $css): ?string
    {
        $kept = [];
        foreach (explode(';', $css) as $rule) {
            [$property, $value] = array_map(trim(...), explode(':', $rule, 2) + [1 => '']);
            $property = strtolower($property);
            if (in_array($property, self::STYLES, true)
                && preg_match('/^[#\w\s,.%()\'"-]{1,120}$/u', $value) === 1
                && preg_match('/url|expression|image|var\s*\(|attr\s*\(|env\s*\(/i', $value) !== 1) {
                $kept[$property] = $property.': '.$value;
            }
        }

        return $kept === [] ? null : implode('; ', $kept);
    }
}
