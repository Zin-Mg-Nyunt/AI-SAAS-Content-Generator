<?php

namespace App\Domain\Generation;

use App\Domain\Generation\Enums\OutputLength;

/** Which output lengths a template offers and what each one means (D-071). */
class OutputLengths
{
    /**
     * @return list<array{value: string, amount: string}> in the order short, medium, long
     */
    public static function options(string $templateSlug, string $categorySlug): array
    {
        $options = [];

        foreach (OutputLength::cases() as $length) {
            $amount = self::amount($length, $templateSlug, $categorySlug);

            if ($amount !== null) {
                $options[] = ['value' => $length->value, 'amount' => $amount];
            }
        }

        return $options;
    }

    /** The target sent to the AI model, or null when the template doesn't offer this length. */
    public static function amount(OutputLength $length, string $templateSlug, string $categorySlug): ?string
    {
        $config = (array) config('output_lengths');
        $row = $config['templates'][$templateSlug] ?? $config['categories'][$categorySlug] ?? $config['default'];

        return $row[$length->value] ?? null;
    }
}
