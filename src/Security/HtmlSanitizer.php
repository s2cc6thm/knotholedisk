<?php

declare(strict_types=1);

namespace KnotholeDisk\Security;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use Throwable;

final class HtmlSanitizer
{
    private const ALLOWED_TAGS = ['a', 'blockquote', 'br', 'code', 'div', 'em', 'h2', 'h3', 'h4', 'hr', 'i', 'li', 'ol', 'p', 'pre', 's', 'span', 'strong', 'u', 'ul'];
    private const BLOCKED_TAGS = ['applet', 'base', 'button', 'embed', 'form', 'iframe', 'input', 'link', 'math', 'meta', 'noscript', 'object', 'option', 'script', 'select', 'style', 'svg', 'template', 'textarea'];

    public static function sanitize(string $html): string
    {
        if (!class_exists(DOMDocument::class)) {
            return self::escape($html);
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><div id="safe-public-html-root">' . $html . '</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
            );
            if (!$loaded) {
                return self::escape($html);
            }
            $roots = (new DOMXPath($document))->query('//*[@id="safe-public-html-root"]');
            $root = $roots instanceof DOMNodeList ? $roots->item(0) : null;
            if (!$root instanceof DOMNode) {
                return self::escape($html);
            }
            $output = '';
            foreach ($root->childNodes as $child) {
                $output .= self::renderNode($child);
            }
            return $output;
        } catch (Throwable) {
            return self::escape($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }

    private static function renderNode(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return self::escape((string) $node->nodeValue);
        }
        if (!$node instanceof DOMElement) {
            return '';
        }

        $tag = strtolower($node->nodeName);
        if (in_array($tag, self::BLOCKED_TAGS, true)) {
            return '';
        }

        $children = '';
        foreach ($node->childNodes as $child) {
            $children .= self::renderNode($child);
        }
        if (!in_array($tag, self::ALLOWED_TAGS, true)) {
            return $children;
        }

        $attributes = '';
        if ($tag === 'a' && $node->hasAttribute('href')) {
            $href = self::safeHref($node->getAttribute('href'));
            if ($href !== null) {
                $attributes .= ' href="' . self::escape($href) . '"';
            }
        }
        if ($tag === 'a' && $node->hasAttribute('title')) {
            $attributes .= ' title="' . self::escape($node->getAttribute('title')) . '"';
        }
        if ($tag === 'br' || $tag === 'hr') {
            return '<' . $tag . $attributes . '>';
        }
        return '<' . $tag . $attributes . '>' . $children . '</' . $tag . '>';
    }

    private static function safeHref(string $href): ?string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($href === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $href) === 1 || str_starts_with($href, '//')) {
            return null;
        }
        $scheme = parse_url($href, PHP_URL_SCHEME);
        if ($scheme !== null && !in_array(strtolower((string) $scheme), ['http', 'https', 'mailto'], true)) {
            return null;
        }
        return $href;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
