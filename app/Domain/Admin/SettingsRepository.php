<?php

namespace App\Domain\Admin;

use App\Domain\Admin\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Admin settings (HLD A7 row 9), one row per group. Missing rows and missing
 * keys fall back to the defaults here. All rows are cached together and kept in
 * memory, so a request reads the cache store at most once (D-038).
 * SMTP server settings are not stored here (D-037).
 */
class SettingsRepository
{
    public const string CACHE_KEY = 'settings';

    /** @var array<string, array<string, mixed>>|null */
    private ?array $loaded = null;

    /**
     * @return array<string, mixed>
     */
    public function group(string $group): array
    {
        $defaults = $this->defaults();

        if (! array_key_exists($group, $defaults)) {
            throw new InvalidArgumentException("Unknown settings group [{$group}].");
        }

        return array_replace($defaults[$group], $this->stored()[$group] ?? []);
    }

    /**
     * Saves the given keys of a group; the others keep their value.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(string $group, array $values): void
    {
        $unknown = array_diff_key($values, $this->group($group));

        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown settings: '.implode(', ', array_keys($unknown)).'.');
        }

        DB::transaction(function () use ($group, $values): void {
            $current = Setting::query()->lockForUpdate()->find($group)->value ?? [];

            Setting::query()->updateOrCreate(['key' => $group], ['value' => array_replace($current, $values)]);

            DB::afterCommit(fn () => $this->forget());
        });
    }

    public function forget(): void
    {
        $this->loaded = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function stored(): array
    {
        return $this->loaded ??= Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => Setting::query()->get(['key', 'value'])
                ->mapWithKeys(fn (Setting $setting): array => [$setting->key => $setting->value])
                ->all(),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function defaults(): array
    {
        return [
            // Placeholders until the owner provides the launch content (HLD G-34).
            'general' => [
                'site_name' => config('app.name'),
                'description' => 'Placeholder: template-based AI writing in English and Burmese.',
                'logo_path' => null,
                'favicon_path' => null,
                'support_email' => null,
                'social_links' => [],
            ],
            'registration' => ['enabled' => true],
            'credits' => ['signup_bonus' => 20, 'generation_cost' => 1],
            // Null means the sender from MAIL_FROM_* (D-037).
            'email' => ['from_name' => null, 'from_address' => null],
            'maintenance' => [
                'enabled' => false,
                'message' => "We're doing some maintenance. New sign-ups and purchases are paused.",
            ],
        ];
    }
}
