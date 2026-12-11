<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The editor's Save (HLD B4.2). The limits protect the HTML parser, which gets very slow on deeply
 * nested input (D-049): bytes and the number of `<` are both checked before it runs.
 */
class UpdateContentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content_html' => ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (strlen($value) > (int) config('content.max_html_bytes') || substr_count($value, '<') > (int) config('content.max_html_tags')) {
                    $fail('This content is too long to save.');
                } elseif (! mb_check_encoding($value, 'UTF-8')) {
                    $fail('This content contains characters that cannot be saved.');
                }
            }],
        ];
    }
}
