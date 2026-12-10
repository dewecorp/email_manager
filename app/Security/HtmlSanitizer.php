<?php

declare(strict_types=1);

namespace App\Security;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allowlist HTML sanitizer for rendering untrusted email bodies.
 */
final class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'a', 'b', 'blockquote', 'br', 'caption', 'code', 'div', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'hr', 'i', 'img', 'li', 'ol', 'p', 'pre', 's', 'small', 'span', 'strong', 'table', 'tbody', 'td',
        'tfoot', 'th', 'thead', 'tr', 'u', 'ul', 'sup', 'sub',
    ];

    private const GLOBAL_ATTRS = ['title', 'dir', 'lang'];
    private const TAG_ATTRS = [
        'a' => ['href'],
        'img' => ['src', 'alt', 'width', 'height'],
        'td' => ['colspan', 'rowspan', 'align'],
        'th' => ['colspan', 'rowspan', 'align'],
        'table' => ['cellpadding', 'cellspacing', 'border', 'width'],
    ];

    public static function clean(string $html, bool $blockRemoteImages = false): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        if (mb_strlen($html) > 2_000_000) {
            $html = mb_substr($html, 0, 2_000_000);
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $doc->loadHTML(
                '<?xml encoding="UTF-8"><!DOCTYPE html><html><body>' . $html . '</body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (!$loaded) {
            return nl2br(htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }

        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body instanceof DOMElement) {
            return '';
        }

        self::walk($body, $blockRemoteImages);

        $output = '';
        foreach ($body->childNodes as $child) {
            $output .= $doc->saveHTML($child);
        }

        return trim($output);
    }

    private static function walk(DOMNode $node, bool $blockRemoteImages): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMComment) {
                $node->removeChild($child);
                continue;
            }

            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea', 'select', 'option', 'link', 'meta', 'base', 'svg', 'math'], true)) {
                $node->removeChild($child);
                continue;
            }

            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                self::walk($child, $blockRemoteImages);
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            self::cleanAttributes($child, $tag, $blockRemoteImages);

            if ($tag === 'a') {
                $child->setAttribute('target', '_blank');
                $child->setAttribute('rel', 'noopener noreferrer');
            }

            self::walk($child, $blockRemoteImages);
        }
    }

    private static function cleanAttributes(DOMElement $element, string $tag, bool $blockRemoteImages): void
    {
        $allowed = array_merge(self::GLOBAL_ATTRS, self::TAG_ATTRS[$tag] ?? []);

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);

            if (!in_array($name, $allowed, true)) {
                $element->removeAttribute($attribute->name);
                continue;
            }

            $value = trim($attribute->value);

            if ($name === 'href') {
                if (!self::safeUrl($value, ['http', 'https', 'mailto'])) {
                    $element->removeAttribute('href');
                }
            }

            if ($name === 'src') {
                if (!self::safeUrl($value, ['https', 'http', 'cid', 'relative'])) {
                    $element->removeAttribute('src');
                    continue;
                }

                if ($blockRemoteImages && preg_match('#^https?://#i', $value)) {
                    $element->setAttribute('data-blocked-src', $value);
                    $element->removeAttribute('src');
                    $element->setAttribute('data-blocked-image', '1');
                    $element->setAttribute('alt', trim($element->getAttribute('alt')) !== '' ? $element->getAttribute('alt') : 'Gambar eksternal diblokir');
                }
            }
        }

        if ($tag === 'img' && !$element->hasAttribute('src') && !$element->hasAttribute('data-blocked-src')) {
            $element->parentNode?->removeChild($element);
        }
    }

    /** @param array<int, string> $allowedSchemes */
    private static function safeUrl(string $url, array $allowedSchemes): bool
    {
        $url = trim($url);

        if ($url === '' || str_contains($url, "\n") || str_contains($url, "\r")) {
            return false;
        }

        if (str_starts_with($url, '#')) {
            return true;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if ($scheme === '') {
            return in_array('relative', $allowedSchemes, true)
                && (str_starts_with($url, '/') || str_starts_with($url, './'));
        }

        if (in_array($scheme, $allowedSchemes, true)) {
            if ($scheme === 'cid') {
                return (bool) preg_match('/^cid:[A-Za-z0-9@._-]+$/', $url);
            }

            return true;
        }

        return false;
    }
}
