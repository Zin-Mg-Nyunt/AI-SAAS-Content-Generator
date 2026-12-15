<?php

namespace App\Domain\Admin;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Saves the five Settings tabs (HLD A7 row 9, B5.7). Each save changes one settings group and
 * writes its audit entry in the same transaction; the settings cache is cleared once it commits.
 * A save that changes nothing writes no entry. Values arrive validated by the form requests.
 */
class UpdateSiteSettings
{
    public const array SOCIAL_PLATFORMS = ['facebook', 'instagram', 'x', 'linkedin', 'youtube', 'tiktok'];

    public const int DESCRIPTION_MAX = 300;

    public const int MAINTENANCE_MESSAGE_MAX = 300;

    /** Both credit values: whole numbers up to the largest package (D-060). */
    public const int CREDITS_MAX = 1_000_000;

    public function __construct(private SettingsRepository $settings, private AdminAudit $audit) {}

    /**
     * @param  array{site_name: string, description: string, support_email: string|null, social_links: array<string, string>}  $values
     * @param  array<string, UploadedFile|false>  $images  'logo' / 'favicon': a file replaces the image, false removes it
     */
    public function general(User $admin, array $values, array $images = []): void
    {
        $written = [];
        $replaced = [];

        try {
            DB::transaction(function () use ($admin, $values, $images, &$written, &$replaced): void {
                $before = $this->settings->group('general');
                $paths = [];

                foreach (['logo', 'favicon'] as $kind) {
                    if (! array_key_exists($kind, $images)) {
                        continue;
                    }

                    $image = $images[$kind];
                    $paths["{$kind}_path"] = $image instanceof UploadedFile ? $this->store($image, $written) : null;

                    if (filled($before["{$kind}_path"])) {
                        $replaced[] = (string) $before["{$kind}_path"];
                    }
                }

                $this->save('general', $admin, $before, [...$values, ...$paths]);
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($written);

            throw $exception;
        }

        // Only now that the new settings are committed: nothing refers to the old files any more.
        Storage::disk('public')->delete($replaced);
    }

    public function registration(User $admin, bool $enabled): void
    {
        $this->saveGroup('registration', $admin, ['enabled' => $enabled]);
    }

    public function credits(User $admin, int $signupBonus, int $generationCost): void
    {
        $this->saveGroup('credits', $admin, ['signup_bonus' => $signupBonus, 'generation_cost' => $generationCost]);
    }

    public function email(User $admin, string $fromName, string $fromAddress): void
    {
        $this->saveGroup('email', $admin, ['from_name' => $fromName, 'from_address' => $fromAddress]);
    }

    public function maintenance(User $admin, bool $enabled, string $message): void
    {
        $this->saveGroup('maintenance', $admin, ['enabled' => $enabled, 'message' => $message]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function saveGroup(string $group, User $admin, array $values): void
    {
        DB::transaction(fn () => $this->save($group, $admin, $this->settings->group($group), $values));
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function save(string $group, User $admin, array $before, array $after): void
    {
        // Keys the save doesn't carry keep their value.
        $after = array_replace($before, $after);

        if ($before == $after) {
            return;
        }

        $this->settings->update($group, $after);
        $this->audit->record($admin, "settings.{$group}_updated", 'settings', null, $before, $after);
    }

    /**
     * @param  list<string>  $written
     */
    private function store(UploadedFile $file, array &$written): string
    {
        $path = $file->store('branding', 'public');

        if ($path === false) {
            throw new RuntimeException('The image could not be stored.');
        }

        $written[] = $path;

        return $path;
    }
}
