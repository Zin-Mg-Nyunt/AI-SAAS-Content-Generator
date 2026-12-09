<?php

namespace App\Http\Requests;

use App\Domain\Catalog\ManageCustomTones;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CustomToneRequest extends FormRequest
{
    public const int NAME_MAX = 60;

    public const int SAMPLE_MIN = 50;

    public const int SAMPLE_MAX = 3000;

    public const int DESCRIPTION_MAX = 300;

    /**
     * Limits follow HLD U4. The 20-tone limit and the unique name are checked under a lock in
     * ManageCustomTones.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.self::NAME_MAX],
            'sample_content' => ['required', 'string', 'min:'.self::SAMPLE_MIN, 'max:'.self::SAMPLE_MAX],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX],
        ];
    }

    /**
     * @return array{maxTones: int, nameMax: int, sampleMin: int, sampleMax: int, descriptionMax: int}
     */
    public static function limits(): array
    {
        return [
            'maxTones' => ManageCustomTones::MAX_PER_USER,
            'nameMax' => self::NAME_MAX,
            'sampleMin' => self::SAMPLE_MIN,
            'sampleMax' => self::SAMPLE_MAX,
            'descriptionMax' => self::DESCRIPTION_MAX,
        ];
    }
}
