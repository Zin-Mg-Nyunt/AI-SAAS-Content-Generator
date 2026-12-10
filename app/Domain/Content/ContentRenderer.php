<?php

namespace App\Domain\Content;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\StringContainerHelper;

/**
 * Turns the model's Markdown into the HTML saved with the content (D-047): GitHub-flavoured
 * CommonMark (tables, strikethrough, task lists, as Str::markdown did) with raw HTML
 * stripped, unsafe links (javascript:, data: …) removed and every image reduced to its alt text, so
 * generated content can never make the reader's browser call an outside server. Phase 8 adds the
 * editor sanitiser.
 */
class ContentRenderer
{
    public function toHtml(string $markdown): string
    {
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addEventListener(DocumentParsedEvent::class, $this->replaceImagesWithAltText(...));

        return trim((new MarkdownConverter($environment))->convert($markdown)->getContent());
    }

    private function replaceImagesWithAltText(DocumentParsedEvent $event): void
    {
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Image) {
                $node->replaceWith(new Text(StringContainerHelper::getChildText($node)));
            }
        }
    }
}
