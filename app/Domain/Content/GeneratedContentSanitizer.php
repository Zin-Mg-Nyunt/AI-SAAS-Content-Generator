<?php

namespace App\Domain\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans the HTML rendered from the model's Markdown before it is saved (D-050). A separate
 * allow-list from the editor's ContentSanitizer, which stays unchanged: generated content keeps
 * H4-H6 and tables, which the editor's Save reduces to text (D-049).
 *
 * Kept: text structure only. No element can run code, load anything or style the page:
 * - blocks: p, h1-h6, blockquote, pre, hr, ul, ol (`start`: digits only), li;
 * - tables: table, thead, tbody, tr, th, td (`align`: left / center / right only);
 * - inline: br, strong, em, del, s, code;
 * - links: a[href] with http, https or mailto only, forced `rel="noopener noreferrer"` and
 *   `target="_blank"` (as the editor, HLD B4.2).
 * Everything else is removed with its text kept (task-list checkboxes, `class`, `title`, `id`,
 * any `style` or `on*` attribute, images); script, style, embedded and form content goes with
 * its tag.
 */
class GeneratedContentSanitizer
{
    private const array ELEMENTS = [
        'p', 'br', 'strong', 'em', 'del', 's', 'code', 'pre', 'blockquote', 'hr',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'li',
        'table', 'thead', 'tbody', 'tr',
    ];

    private const array DROPPED = ['script', 'style', 'template', 'noscript', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'svg', 'math', 'textarea', 'select'];

    private ?HtmlSanitizer $sanitizer = null;

    public function clean(string $html): string
    {
        return trim(($this->sanitizer ??= new HtmlSanitizer($this->config()))->sanitize($html));
    }

    private function config(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Block)
            // Generated output can be long; the size is bounded by the model's output tokens.
            ->withMaxInputLength(-1)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->withAttributeSanitizer(new AllowedValueSanitizer(['th', 'td'], 'align', '/^(left|center|right)$/iD'))
            ->withAttributeSanitizer(new AllowedValueSanitizer(['ol'], 'start', '/^\d{1,6}$/D'))
            ->allowElement('a', ['href'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->forceAttribute('a', 'target', '_blank')
            ->allowElement('ol', ['start'])
            ->allowElement('th', ['align'])
            ->allowElement('td', ['align']);

        foreach (self::ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }

        foreach (self::DROPPED as $element) {
            $config = $config->dropElement($element);
        }

        return $config;
    }
}
