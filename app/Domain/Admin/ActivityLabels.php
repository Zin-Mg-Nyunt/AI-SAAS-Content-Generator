<?php

namespace App\Domain\Admin;

use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Readable targets for audit entries, e.g. "Template #12 Blog Article Writer" or "Deleted user #42"
 * (HLD A7). Looks up each target type once per list.
 */
class ActivityLabels
{
    /** Audit target type => model class and label prefix. */
    private const array TARGETS = [
        'user' => [User::class, 'User'],
        'template' => [Template::class, 'Template'],
        'category' => [TemplateCategory::class, 'Category'],
        'tone' => [SystemTone::class, 'Tone'],
        'package' => [CreditPackage::class, 'Package'],
        'ai_provider' => [AiProvider::class, 'Provider'],
        'ai_provider_model' => [AiProviderModel::class, 'Model'],
    ];

    /** Targets that are one thing, not a list of rows. */
    private const array SINGLES = ['settings' => 'Site settings'];

    /**
     * @param  Collection<int, AdminActivityLog>  $logs
     * @return array<int, string> keyed by log id
     */
    public function for(Collection $logs): array
    {
        $names = [];

        foreach ($logs->groupBy('target_type') as $type => $group) {
            if (! isset(self::TARGETS[$type])) {
                continue;
            }

            /** @var class-string<Model> $class */
            $class = self::TARGETS[$type][0];
            $ids = $group->pluck('target_id')->filter()->unique()->values();
            $query = $class === CreditPackage::class
                ? CreditPackage::withTrashed()->whereKey($ids)
                : $class::query()->whereKey($ids);

            $names[$type] = $query->get()->keyBy(fn (Model $model): int => (int) $model->getKey());
        }

        return $logs->mapWithKeys(fn (AdminActivityLog $log): array => [$log->id => $this->label($log, $names[$log->target_type] ?? collect())])->all();
    }

    /**
     * @param  Collection<int, Model>  $found
     */
    private function label(AdminActivityLog $log, Collection $found): string
    {
        $type = (string) $log->target_type;

        if (isset(self::SINGLES[$type])) {
            return self::SINGLES[$type];
        }

        $prefix = self::TARGETS[$log->target_type][1] ?? ucfirst((string) ($log->target_type ?? 'System'));

        if ($log->target_id === null) {
            return $log->target_type === null ? 'System' : "{$prefix} list";
        }

        $model = $found->get($log->target_id);

        return match (true) {
            $model instanceof User && $model->status === UserStatus::Deleted => "Deleted user #{$log->target_id}",
            $model === null => 'Deleted '.mb_strtolower($prefix)." #{$log->target_id}",
            default => trim("{$prefix} #{$log->target_id} ".(string) ($model->getAttribute('name') ?? $model->getAttribute('label') ?? '')),
        };
    }
}
