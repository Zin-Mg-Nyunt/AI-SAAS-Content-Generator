<?php

namespace App\Domain\Providers\Data;

use App\Domain\Providers\Exceptions\ProviderNotConfigured;
use App\Domain\Providers\Models\AiProviderModel;
use SensitiveParameter;

/**
 * Everything a driver needs for one model. Built only in the worker or an admin test, because it
 * holds the decrypted key; `__debugInfo` and serialisation never show the key.
 */
final readonly class ProviderModelConfig
{
    public function __construct(
        public int $providerModelId,
        public string $driver,
        public string $modelId,
        #[SensitiveParameter] private string $apiKey,
        public string $baseUrl,
        public int $firstTokenTimeoutSeconds,
        public int $maxOutputTokens,
        public ?string $thinkingLevel,
    ) {}

    /**
     * @throws ProviderNotConfigured
     */
    public static function fromModel(AiProviderModel $model): self
    {
        $provider = $model->provider;
        $apiKey = $provider->credentials['api_key'] ?? null;

        if (! is_string($apiKey) || $apiKey === '') {
            throw ProviderNotConfigured::missingKey();
        }

        // Model ids contain dots (gemini-3.5-…), so the map is read whole, not with dot notation.
        $settings = (array) config("ai.{$provider->driver}.models", []);
        $modelSettings = $settings[$model->model_id] ?? null;

        if (! is_array($modelSettings) || ! isset($modelSettings['max_output_tokens'])) {
            throw ProviderNotConfigured::missingModelSettings($model->model_id);
        }

        $override = config("ai.{$provider->driver}.max_output_tokens");

        return new self(
            providerModelId: $model->id,
            driver: $provider->driver,
            modelId: $model->model_id,
            apiKey: $apiKey,
            baseUrl: rtrim($provider->base_url ?: (string) config("ai.{$provider->driver}.base_url"), '/'),
            firstTokenTimeoutSeconds: $model->first_token_timeout_s,
            maxOutputTokens: (int) ($override ?: $modelSettings['max_output_tokens']),
            thinkingLevel: $modelSettings['thinking_level'] ?? null,
        );
    }

    public function apiKey(): string
    {
        return $this->apiKey;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['providerModelId' => $this->providerModelId, 'modelId' => $this->modelId, 'apiKey' => '[hidden]'];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new \LogicException('ProviderModelConfig holds a credential and is never serialised.');
    }
}
