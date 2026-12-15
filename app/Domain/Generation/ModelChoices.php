<?php

namespace App\Domain\Generation;

use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Models\AiProviderModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The AI models a user can choose from (D-069, D-070): every model the admin has switched on. Only
 * models that could run are listed (with a key, limits and developer settings). One that is cooling
 * down or out of its daily quota stays listed as unavailable; one that is switched off disappears.
 * Users never see limits, usage or health details.
 */
class ModelChoices
{
    /**
     * @return list<array{id: int, name: string, description: string|null, languages: list<string>, unavailable: 'cooldown'|'quota'|null}>
     */
    public function options(): array
    {
        $models = $this->offered();
        $used = $this->requestsToday();

        /** @var list<array{id: int, name: string, description: string|null, languages: list<string>, unavailable: 'cooldown'|'quota'|null}> $options */
        $options = $models->map(fn (AiProviderModel $model): array => [
            'id' => $model->id,
            'name' => $model->model_id,
            'description' => $model->user_description ?? self::defaultDescription($model->model_id),
            'languages' => $model->languages,
            'unavailable' => $this->unavailable($model, $used),
        ])->values()->all();

        return $options;
    }

    /** The developer's description, shown until the admin writes one; ids contain dots, so the list is read whole. */
    public static function defaultDescription(string $modelId): ?string
    {
        return ((array) config('ai.gemini.models', []))[$modelId]['description'] ?? null;
    }

    /**
     * Checks a user's choice before any credit is reserved.
     *
     * @throws ValidationException
     */
    public function assertUsable(int $modelId, string $language): void
    {
        $model = $this->offered()->firstWhere('id', $modelId);

        $problem = match (true) {
            $model === null => 'This AI model is no longer available. Choose another one.',
            ! in_array($language, $model->languages, true) => "This AI model doesn't support the chosen language. Choose another one.",
            $this->unavailable($model, $this->requestsToday()) !== null => 'This AI model is not available right now. Choose another one or try again later.',
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['model_id' => $problem]);
        }
    }

    /**
     * @return Collection<int, AiProviderModel>
     */
    private function offered(): Collection
    {
        return AiProviderModel::query()
            ->with(['provider', 'healthState'])
            ->where('is_enabled', true)
            ->whereNotNull(['rpm_limit', 'tpm_limit', 'rpd_limit'])
            ->whereRelation('provider', 'is_enabled', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get()
            ->filter(fn (AiProviderModel $model): bool => ($model->provider->credentials['api_key'] ?? '') !== ''
                && array_key_exists($model->model_id, (array) config("ai.{$model->provider->driver}.models", [])))
            ->values();
    }

    /**
     * @param  Collection<int, int>  $used  requests today by model id
     * @return 'cooldown'|'quota'|null
     */
    private function unavailable(AiProviderModel $model, Collection $used): ?string
    {
        $state = $model->healthState;

        return match (true) {
            // After its cooldown the next call is the recovery check, so it can be chosen again.
            $state?->status === HealthStatus::CoolingDown && ($state->cooldown_until?->isFuture() ?? false) => 'cooldown',
            ($used[$model->id] ?? 0) >= (int) $model->rpd_limit => 'quota',
            default => null,
        };
    }

    /**
     * @return Collection<int, int>
     */
    private function requestsToday(): Collection
    {
        // The provider's quota day, as ProviderSlots counts it.
        $dayStart = now((string) config('ai.quota_day_timezone'))->startOfDay()->setTimezone((string) config('app.timezone'));

        return DB::table('provider_usage_windows')->where('window', 'day')->where('window_start', $dayStart)
            ->pluck('requests', 'provider_model_id')->map(fn (mixed $count): int => (int) $count);
    }
}
