<?php

namespace App\Domain\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Reduces a `style` attribute to a single `text-align` declaration, or removes it. The value is
 * rebuilt from the matched keyword, so nothing else the client wrote survives.
 */
final readonly class TextAlignSanitizer implements AttributeSanitizerInterface
{
    /**
     * @param  list<string>  $elements
     */
    public function __construct(private array $elements) {}

    /**
     * @return list<string>
     */
    public function getSupportedElements(): array
    {
        return $this->elements;
    }

    /**
     * @return list<string>
     */
    public function getSupportedAttributes(): array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if (preg_match('/^\s*text-align\s*:\s*(left|center|right|justify)\s*;?\s*$/iD', $value, $matches) !== 1) {
            return null;
        }

        return 'text-align: '.strtolower($matches[1]);
    }
}
