<?php

namespace App\Domain\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans the editor HTML before it is saved (HLD B4.2, C7.4; D-049). An allow-list: any other
 * tag is removed but its text is kept, except for the tags in DROPPED, whose content is code or
 * embedded material and goes with them. The only attributes kept are `href` on links (http, https
 * and mailto) and a `text-align` style on paragraphs and headings.
 *
 * `<style>` and `<title>` can't be dropped: Symfony treats them as head elements and ignores the
 * rule in body content, so their text stays behind as escaped, inert text.
 *
 * The caller limits the request size and rejects invalid UTF-8, which would come back empty.
 */
class ContentSanitizer
{
    private const array ELEMENTS = ['p', 'br', 'strong', 'em', 'u', 's', 'h1', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'hr'];

    private const array ALIGNABLE = ['p', 'h1', 'h2', 'h3'];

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
            // The default of 20,000 characters would silently cut a long article.
            ->withMaxInputLength(-1)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->withAttributeSanitizer(new TextAlignSanitizer(self::ALIGNABLE))
            ->allowElement('a', ['href'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->forceAttribute('a', 'target', '_blank');

        foreach (self::ELEMENTS as $element) {
            $config = $config->allowElement($element, in_array($element, self::ALIGNABLE, true) ? ['style'] : []);
        }

        foreach (self::DROPPED as $element) {
            $config = $config->dropElement($element);
        }

        return $config;
    }
}
