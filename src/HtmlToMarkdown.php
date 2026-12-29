<?php

declare(strict_types=1);

namespace Mitalteli\Webtrees\Module\SharedNoteStories;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * The stories of webtrees are HTML, but notes are text or Markdown. Scripts, styles, frames,
 * event handlers and dangerous URLs are dropped.
 */
final class HtmlToMarkdown
{
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'head', 'form'];

    public static function convert(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        // Plain text stories are kept as they are.
        if (preg_match('/<[a-zA-Z!\/]/', $html) !== 1) {
            return trim(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body     = $document->getElementsByTagName('body')->item(0);
        $markdown = $body === null ? '' : self::children($body);
        $markdown = (string) preg_replace('/[ \t]+\n/', "\n", $markdown);
        $markdown = (string) preg_replace('/\n{3,}/', "\n\n", $markdown);

        return trim($markdown);
    }

    private static function children(DOMNode $node): string
    {
        $out = '';

        foreach ($node->childNodes as $child) {
            $piece = self::node($child);

            // HTML indentation between tags must not become Markdown indentation.
            if ($out === '' || substr($out, -1) === "\n") {
                $piece = ltrim($piece, ' ');
            }

            $out .= $piece;
        }

        return $out;
    }

    private static function node(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            $text = (string) preg_replace('/\s+/u', ' ', $node->textContent);
            $text = (string) preg_replace('/([\\\\`*\[\]<])|((?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}]))/u', '\\\\$0', $text);

            // Characters that would start a heading, list or quote at the beginning of a line.
            return (string) preg_replace('/^( ?)(#|>|[-+] |(\d+)(?=[.)] ))/', '$1\\\\$2', $text);
        }

        if (!$node instanceof DOMElement) {
            return '';
        }

        $tag = strtolower($node->nodeName);

        if (in_array($tag, self::DROP, true)) {
            return '';
        }

        if ($tag === 'br') {
            return "\n";
        }

        if ($tag === 'hr') {
            return "\n\n---\n\n";
        }

        if ($tag === 'img') {
            $src = self::url($node->getAttribute('src'));

            return $src === '' ? '' : '![' . str_replace(['[', ']'], '', $node->getAttribute('alt')) . '](' . $src . ')';
        }

        if ($tag === 'ul' || $tag === 'ol') {
            return "\n\n" . self::listItems($node, $tag === 'ol') . "\n\n";
        }

        if ($tag === 'table') {
            return "\n\n" . self::table($node) . "\n\n";
        }

        if ($tag === 'pre') {
            return "\n\n```\n" . trim(str_replace('```', "'''", $node->textContent), "\n") . "\n```\n\n";
        }

        $inner = self::children($node);

        switch ($tag) {
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                return "\n\n" . str_repeat('#', (int) $tag[1]) . ' ' . trim($inner) . "\n\n";
            case 'p':
            case 'div':
                return "\n\n" . trim($inner) . "\n\n";
            case 'blockquote':
                return "\n\n" . preg_replace('/^/m', '> ', trim($inner)) . "\n\n";
            case 'strong':
            case 'b':
                return self::wrap($inner, '**');
            case 'em':
            case 'i':
                return self::wrap($inner, '*');
            case 'a':
                $href = self::url($node->getAttribute('href'));

                return $href === '' || trim($inner) === '' ? $inner : '[' . trim($inner) . '](' . $href . ')';
            default:
                return $inner;
        }
    }

    private static function wrap(string $inner, string $mark): string
    {
        $text = trim($inner);

        if ($text === '') {
            return $inner;
        }

        return (ltrim($inner) !== $inner ? ' ' : '') . $mark . $text . $mark . (rtrim($inner) !== $inner ? ' ' : '');
    }

    private static function listItems(DOMElement $list, bool $ordered): string
    {
        $items  = [];
        $number = 0;

        foreach ($list->childNodes as $item) {
            if ($item instanceof DOMElement && strtolower($item->nodeName) === 'li') {
                $marker  = $ordered ? ++$number . '. ' : '- ';
                $text    = (string) preg_replace('/\n{2,}/', "\n", trim(self::children($item)));
                $items[] = $marker . str_replace("\n", "\n" . str_repeat(' ', strlen($marker)), $text);
            }
        }

        return implode("\n", $items);
    }

    private static function table(DOMElement $table): string
    {
        $rows = [];

        foreach ($table->getElementsByTagName('tr') as $tr) {
            $cells = [];

            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array(strtolower($cell->nodeName), ['td', 'th'], true)) {
                    $cells[] = str_replace(["\n", '|'], [' ', '\\|'], trim(self::children($cell)));
                }
            }

            $rows[] = '| ' . implode(' | ', $cells) . ' |';

            if (count($rows) === 1) {
                $rows[] = '|' . str_repeat(' --- |', max(1, count($cells)));
            }
        }

        return implode("\n", $rows);
    }

    private static function url(string $url): string
    {
        $url = trim((string) preg_replace('/[\x00-\x20]/', '', $url));

        // Allow http(s), mailto and relative URLs only.
        if ($url === '' || (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url) === 1 && preg_match('/^(?:https?|mailto):/i', $url) !== 1)) {
            return '';
        }

        return str_replace(['(', ')', '<', '>'], ['%28', '%29', '%3C', '%3E'], $url);
    }
}
