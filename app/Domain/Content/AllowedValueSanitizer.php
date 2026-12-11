<?php

namespace App\Domain\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps one attribute only when its whole value matches a pattern, rebuilt in lower case;
 * otherwise the attribute is removed. Used for structural attributes of generated content
 * (`align` on table cells, `start` on ordered lists), whose values are a closed set.
 */
final readonly class AllowedValueSanitizer implements AttributeSanitizerInterface
{
    /**
     * @param  list<string>  $elements
     */
    public function __construct(
        private array $elements,
        private string $attribute,
        private string $pattern,
    ) {}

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
        return [$this->attribute];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return preg_match($this->pattern, trim($value)) === 1 ? strtolower(trim($value)) : null;
    }
}
