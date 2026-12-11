<?php

namespace App\Domain\Content;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Plain text of stored content HTML (HLD B4.1, B4.3): blocks on their own lines and list markers
 * kept. Heading markers are added only for the TXT export.
 */
class HtmlToText
{
    private const array BLOCKS = ['p', 'div', 'ul', 'ol', 'table', 'blockquote', 'pre', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr'];

    public function convert(string $html, bool $headingMarkers = false): string
    {
        if (trim($html) === '') {
            return '';
        }

        $body = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, LIBXML_NOERROR, 'UTF-8')->body;
        $text = $body === null ? '' : $this->children($body, $headingMarkers);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text), "\n ");
    }

    private function children(Node $node, bool $headingMarkers): string
    {
        $out = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof Text) {
                // Whitespace between tags is layout of the markup, not content.
                $isLayout = trim($child->data) === '' && str_contains($child->data, "\n");
                $out .= $isLayout ? '' : $child->data;
            } elseif ($child instanceof Element) {
                $out = $this->append($out, $child, $headingMarkers);
            }
        }

        return $out;
    }

    private function append(string $out, Element $element, bool $headingMarkers): string
    {
        $tag = $element->localName;

        $text = match (true) {
            $tag === 'br' => "\n",
            $tag === 'hr' => '---',
            $tag === 'ul' || $tag === 'ol' => $this->list($element, $headingMarkers),
            $tag === 'blockquote' => (string) preg_replace('/^/m', '> ', trim($this->children($element, $headingMarkers))),
            $tag === 'tr' => $this->row($element, $headingMarkers)."\n",
            $headingMarkers && preg_match('/^h([1-6])$/', (string) $tag, $level) === 1 => str_repeat('#', (int) $level[1]).' '.trim($this->children($element, $headingMarkers)),
            default => $this->children($element, $headingMarkers),
        };

        if (! in_array($tag, self::BLOCKS, true)) {
            return $out.$text;
        }

        $before = $out === '' ? '' : rtrim($out, "\n ")."\n\n";

        return $before.trim($text, "\n")."\n\n";
    }

    private function list(Element $list, bool $headingMarkers): string
    {
        $number = max(1, (int) ($list->getAttribute('start') ?? 1));
        $lines = [];

        foreach ($list->children as $item) {
            $marker = $list->localName === 'ol' ? $number++.'. ' : '- ';
            // A nested list or second paragraph stays under its item, indented.
            $body = trim((string) preg_replace("/\n{2,}/", "\n", $this->children($item, $headingMarkers)));
            $lines[] = $marker.str_replace("\n", "\n".str_repeat(' ', strlen($marker)), $body);
        }

        return implode("\n", $lines);
    }

    private function row(Element $row, bool $headingMarkers): string
    {
        $cells = [];

        foreach ($row->children as $cell) {
            $cells[] = trim($this->children($cell, $headingMarkers));
        }

        return implode(' | ', $cells);
    }
}
