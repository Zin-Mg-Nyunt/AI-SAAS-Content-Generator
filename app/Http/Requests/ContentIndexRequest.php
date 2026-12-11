<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Search and filters of Content History. The values come from the address bar, so an invalid one
 * is ignored instead of redirecting.
 */
class ContentIndexRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array{q: ?string, template: ?string, tone: ?string, from: ?string, to: ?string}
     */
    public function filters(): array
    {
        $value = function (string $key, string $pattern): ?string {
            $input = $this->query($key);

            return is_string($input) && mb_check_encoding($input, 'UTF-8') && preg_match($pattern, trim($input)) === 1 ? trim($input) : null;
        };
        $date = function (string $key) use ($value): ?string {
            $day = $value($key, '/^\d{4}-\d{2}-\d{2}$/D');

            return $day !== null && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : null;
        };

        return [
            'q' => $value('q', '/^.{1,200}$/su'),
            'template' => $value('template', '/^\d{1,18}$/D'),
            'tone' => $value('tone', '/^(system|custom):\d{1,18}$/D'),
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }
}
