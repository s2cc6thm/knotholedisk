<?php

declare(strict_types=1);

namespace KnotholeDisk\Update;

final class MarkdownRenderer
{
    public static function render(string $markdown): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($markdown));
        if ($normalized === '') {
            return '';
        }

        $lines = explode("\n", $normalized);
        $html = [];
        $inCodeBlock = false;
        $codeLines = [];
        $listType = null;
        $paragraphLines = [];

        foreach ($lines as $rawLine) {
            $trimmed = trim($rawLine);

            if (preg_match('/^```/', $trimmed)) {
                self::flushParagraph($paragraphLines, $html);
                self::closeList($listType, $html);
                $listType = null;
                if (!$inCodeBlock) {
                    $inCodeBlock = true;
                    $codeLines = [];
                } else {
                    $html[] = '<pre><code>' . htmlspecialchars(implode("\n", $codeLines), ENT_QUOTES, 'UTF-8') . '</code></pre>';
                    $inCodeBlock = false;
                    $codeLines = [];
                }
                continue;
            }

            if ($inCodeBlock) {
                $codeLines[] = $rawLine;
                continue;
            }

            if ($trimmed === '') {
                self::flushParagraph($paragraphLines, $html);
                self::closeList($listType, $html);
                $listType = null;
                continue;
            }

            if (preg_match('/^(#{1,4})\s+(.+)$/', $trimmed, $hMatch)) {
                self::flushParagraph($paragraphLines, $html);
                self::closeList($listType, $html);
                $listType = null;
                $level = strlen($hMatch[1]);
                $html[] = '<h' . $level . '>' . self::renderInline(trim($hMatch[2])) . '</h' . $level . '>';
                continue;
            }

            if (preg_match('/^(-{3,}|\*{3,}|_{3,})$/', $trimmed)) {
                self::flushParagraph($paragraphLines, $html);
                self::closeList($listType, $html);
                $listType = null;
                $html[] = '<hr>';
                continue;
            }

            if (preg_match('/^>\s?(.*)$/', $trimmed, $qMatch)) {
                self::flushParagraph($paragraphLines, $html);
                self::closeList($listType, $html);
                $listType = null;
                $html[] = '<blockquote>' . self::renderInline($qMatch[1]) . '</blockquote>';
                continue;
            }

            if (preg_match('/^[-*+]\s+(.+)$/', $trimmed, $ulMatch)) {
                self::flushParagraph($paragraphLines, $html);
                if ($listType !== 'ul') {
                    self::closeList($listType, $html);
                    $listType = null;
                    $listType = 'ul';
                    $html[] = '<ul>';
                }
                $html[] = '<li>' . self::renderInline($ulMatch[1]) . '</li>';
                continue;
            }

            if (preg_match('/^\d+\.\s+(.+)$/', $trimmed, $olMatch)) {
                self::flushParagraph($paragraphLines, $html);
                if ($listType !== 'ol') {
                    self::closeList($listType, $html);
                    $listType = null;
                    $listType = 'ol';
                    $html[] = '<ol>';
                }
                $html[] = '<li>' . self::renderInline($olMatch[1]) . '</li>';
                continue;
            }

            self::closeList($listType, $html);
            $listType = null;
            $paragraphLines[] = $trimmed;
        }

        if ($inCodeBlock) {
            $html[] = '<pre><code>' . htmlspecialchars(implode("\n", $codeLines), ENT_QUOTES, 'UTF-8') . '</code></pre>';
        }
        self::flushParagraph($paragraphLines, $html);
        self::closeList($listType, $html);
        $listType = null;

        return implode("\n", $html);
    }

    private static function flushParagraph(array &$paragraphLines, array &$html): void
    {
        if (count($paragraphLines) === 0) {
            return;
        }
        $joined = implode('<br>', array_map([self::class, 'renderInline'], $paragraphLines));
        $html[] = '<p>' . $joined . '</p>';
        $paragraphLines = [];
    }

    private static function closeList(?string $listType, array &$html): void
    {
        if ($listType !== null) {
            $html[] = '</' . $listType . '>';
        }
    }

    private static function renderInline(string $text): string
    {
        $codePlaceholders = [];
        $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        $escaped = preg_replace_callback('/`([^`]+)`/', static function (array $m) use (&$codePlaceholders): string {
            $token = '@@CODE_' . count($codePlaceholders) . '@@';
            $codePlaceholders[$token] = '<code>' . $m[1] . '</code>';
            return $token;
        }, $escaped) ?? $escaped;

        $escaped = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s\)]+)\)/i', static function (array $m): string {
            $url = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            if (filter_var($url, FILTER_VALIDATE_URL) === false || !preg_match('/^https?:\/\//i', $url)) {
                return $m[1];
            }
            $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            return '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>';
        }, $escaped) ?? $escaped;

        $escaped = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $escaped) ?? $escaped;

        if (!empty($codePlaceholders)) {
            $escaped = strtr($escaped, $codePlaceholders);
        }

        return $escaped;
    }
}
