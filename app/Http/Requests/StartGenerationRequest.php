<?php

namespace App\Http\Requests;

use App\Domain\Generation\Data\StartGenerationInput;
use App\Domain\Generation\Enums\OutputLength;
use App\Domain\Generation\Enums\ToneType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /generations (HLD B2.1 step 1). Shape only; whether the template and tone are still
 * available is checked by StartGeneration when it builds the snapshot.
 */
class StartGenerationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'template_id' => ['required', 'integer', 'min:1'],
            'prompt' => ['required', 'string', 'max:'.(int) config('generation.prompt_max_length')],
            'tone_type' => ['required', Rule::enum(ToneType::class)],
            'tone_id' => ['required', 'integer', 'min:1'],
            'language' => ['required', Rule::in(['en', 'my'])],
            'model_id' => ['required', 'integer', 'min:1'],
            'output_length' => ['required', Rule::enum(OutputLength::class)],
            'client_request_id' => ['required', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'model_id.*' => 'Choose an AI model.',
            'output_length.*' => 'Choose an output length.',
        ];
    }

    public function toInput(): StartGenerationInput
    {
        return new StartGenerationInput(
            templateId: $this->integer('template_id'),
            prompt: $this->string('prompt')->toString(),
            toneType: ToneType::from($this->string('tone_type')->toString()),
            toneId: $this->integer('tone_id'),
            language: $this->string('language')->toString(),
            clientRequestId: strtolower($this->string('client_request_id')->toString()),
            modelId: $this->integer('model_id'),
            outputLength: OutputLength::from($this->string('output_length')->toString()),
        );
    }
}
