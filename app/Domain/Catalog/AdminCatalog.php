<?php

namespace App\Domain\Catalog;

use App\Domain\Admin\AdminAudit;
use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Catalog\Exceptions\CatalogException;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use App\Domain\Generation\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin catalog (HLD A7, B5.1, B5.2, A8 packages): templates, categories, system tones and credit
 * packages. Every change is audited in the same transaction (a template's system prompt is
 * included, B5.1) and the landing cache is cleared (model observers, plus explicitly after a
 * reorder, which bypasses them). Deactivating never touches a queued generation: it keeps its
 * snapshot. Packages are soft-deleted so payments keep their package.
 */
class AdminCatalog
{
    /** Kind in the URL => model class and audit target type. */
    public const array KINDS = [
        'templates' => [Template::class, 'template'],
        'categories' => [TemplateCategory::class, 'category'],
        'tones' => [SystemTone::class, 'tone'],
        'packages' => [CreditPackage::class, 'package'],
    ];

    /** Icons a template may use: the admin picker's list (resources/js/lib/templateIcons.ts). */
    public const array ICONS = [
        'Briefcase', 'Building2', 'FileText', 'Hash', 'Image', 'Inbox', 'ListTree', 'Mail', 'MailOpen', 'Megaphone',
        'MessageSquare', 'Newspaper', 'PartyPopper', 'Presentation', 'Search', 'ShoppingBag', 'Tag', 'Target',
        'UserRoundSearch', 'Video',
    ];

    public const int DESCRIPTION_MAX = 200;

    public const int PROMPT_MAX = 20000;

    public const int STYLE_MAX = 5000;

    private const int USAGE_DAYS = 30;

    public function __construct(private AdminAudit $audit, private LandingCatalog $landing) {}

    /**
     * @param  array{name: string, category_id: int, description: string, icon: string, system_prompt: string, is_active: bool, sort_order: int}  $fields
     */
    public function saveTemplate(?Template $template, array $fields, User $admin): Template
    {
        return $this->save($template ?? new Template(['slug' => $this->uniqueSlug(Template::class, $fields['name'])]), $fields, 'template', $admin);
    }

    /**
     * @param  array{name: string, is_active: bool, sort_order: int}  $fields
     */
    public function saveCategory(?TemplateCategory $category, array $fields, User $admin): TemplateCategory
    {
        return $this->save($category ?? new TemplateCategory(['slug' => $this->uniqueSlug(TemplateCategory::class, $fields['name'])]), $fields, 'category', $admin);
    }

    /**
     * @param  array{name: string, description: string|null, style_instructions: string, sample_content: string|null, is_active: bool, sort_order: int}  $fields
     */
    public function saveTone(?SystemTone $tone, array $fields, User $admin): SystemTone
    {
        return $this->save($tone ?? new SystemTone, $fields, 'tone', $admin);
    }

    /**
     * Only one package is highlighted: highlighting one clears the others.
     *
     * @param  array{name: string, credits: int, price_cents: int, is_highlighted: bool, is_active: bool, sort_order: int}  $fields
     */
    public function savePackage(?CreditPackage $package, array $fields, User $admin): CreditPackage
    {
        return DB::transaction(function () use ($package, $fields, $admin): CreditPackage {
            if ($fields['is_highlighted']) {
                CreditPackage::query()
                    ->where('is_highlighted', true)
                    ->when($package !== null, fn ($query) => $query->whereKeyNot($package->id))
                    ->update(['is_highlighted' => false, 'updated_at' => now()]);
            }

            return $this->save($package ?? new CreditPackage, $fields, 'package', $admin);
        });
    }

    public function setActive(string $kind, Model $item, bool $active, User $admin): void
    {
        $type = self::KINDS[$kind][1];

        DB::transaction(function () use ($item, $active, $admin, $type): void {
            $before = (bool) $item->getAttribute('is_active');
            $item->forceFill(['is_active' => $active])->save();

            $this->audit->record($admin, $type.($active ? '.activated' : '.deactivated'), $type, (int) $item->getKey(),
                ['is_active' => $before], ['is_active' => $active]);
        });
    }

    /**
     * Saves the whole order in one request (B5.1). The ids must be exactly the current list.
     *
     * @param  list<int>  $ids
     *
     * @throws CatalogException
     */
    public function reorder(string $kind, array $ids, User $admin): void
    {
        [$class, $type] = self::KINDS[$kind];

        DB::transaction(function () use ($class, $type, $ids, $admin): void {
            /** @var class-string<Model> $class */
            $current = $class::query()->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

            if (count($ids) !== count($current) || array_diff($current, $ids) !== []) {
                throw CatalogException::listChanged();
            }

            foreach ($ids as $index => $id) {
                $class::query()->whereKey($id)->update(['sort_order' => $index + 1]);
            }

            $this->audit->record($admin, "{$type}.reordered", $type, null, ['order' => $current], ['order' => $ids]);
        });

        $this->landing->forget();
    }

    /**
     * Templates and tones are removed (history keeps its snapshot names); a category only when
     * it has no templates; a package is soft-deleted.
     *
     * @throws CatalogException
     */
    public function remove(string $kind, Model $item, User $admin): void
    {
        $type = self::KINDS[$kind][1];

        DB::transaction(function () use ($item, $admin, $type): void {
            if ($item instanceof TemplateCategory && ($count = $item->templates()->count()) > 0) {
                throw CatalogException::categoryInUse($count);
            }

            $before = $this->auditable($item);
            $item->delete();

            $this->audit->record($admin, "{$type}.deleted", $type, (int) $item->getKey(), $before, null);
        });
    }

    /**
     * Templates page: the whole catalog, by sort order.
     *
     * @return array{templates: list<array<string, mixed>>, categories: list<array<string, mixed>>}
     */
    public function templatesPage(): array
    {
        $templates = Template::query()->with('category:id,name')->orderBy('sort_order')->orderBy('id')->get();
        $editors = $this->lastEditors('template');
        $usage = Generation::query()
            ->whereNotNull('template_id')
            ->where('created_at', '>=', now()->subDays(self::USAGE_DAYS))
            ->groupBy('template_id')
            ->selectRaw('template_id, COUNT(*) AS uses')
            ->pluck('uses', 'template_id');

        return [
            'templates' => array_values($templates->map(fn (Template $template): array => [
                'id' => $template->id,
                'slug' => $template->slug,
                'name' => $template->name,
                'description' => $template->description,
                'icon' => $template->icon,
                'category_id' => $template->category_id,
                'category_name' => (string) $template->category?->name,
                'system_prompt' => $template->system_prompt,
                'is_active' => $template->is_active,
                'sort_order' => $template->sort_order,
                'updated_at' => $template->updated_at?->toJSON(),
                'updated_by' => $editors[$template->id] ?? '—',
                'used_30d' => (int) ($usage[$template->id] ?? 0),
            ])->all()),
            'categories' => array_values(TemplateCategory::query()->withCount('templates')->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (TemplateCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'is_active' => $category->is_active,
                    'sort_order' => $category->sort_order,
                    'templates_count' => (int) $category->getAttribute('templates_count'),
                ])->all()),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function tonesPage(): array
    {
        return array_values(SystemTone::query()->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (SystemTone $tone): array => [
                'id' => $tone->id,
                'name' => $tone->name,
                'description' => $tone->description,
                'style_instructions' => $tone->style_instructions,
                'sample_content' => $tone->sample_content,
                'is_active' => $tone->is_active,
                'sort_order' => $tone->sort_order,
                'updated_at' => $tone->updated_at?->toJSON(),
            ])->all());
    }

    /**
     * Soft-deleted packages are not listed.
     *
     * @return list<array<string, mixed>>
     */
    public function packagesPage(): array
    {
        return array_values(CreditPackage::query()->withCount('payments')->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (CreditPackage $package): array => [
                'id' => $package->id,
                'name' => $package->name,
                'credits' => $package->credits,
                'price_cents' => $package->price_cents,
                'currency' => $package->currency,
                'is_highlighted' => $package->is_highlighted,
                'is_active' => $package->is_active,
                'sort_order' => $package->sort_order,
                'payments_count' => (int) $package->getAttribute('payments_count'),
                'deleted_at' => null,
            ])->all());
    }

    /**
     * @template TModel of Model
     *
     * @param  TModel  $item
     * @param  array<string, mixed>  $fields
     * @return TModel
     */
    private function save(Model $item, array $fields, string $type, User $admin): Model
    {
        return DB::transaction(function () use ($item, $fields, $type, $admin): Model {
            $created = ! $item->exists;
            $before = $created ? null : $this->auditable($item);

            $item->fill($fields)->save();

            $this->audit->record($admin, $type.($created ? '.created' : '.updated'), $type, (int) $item->getKey(), $before, $this->auditable($item));

            return $item;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function auditable(Model $item): array
    {
        return array_diff_key($item->attributesToArray(), array_flip(['id', 'created_at', 'updated_at', 'deleted_at']))
            + ($item instanceof Template ? ['system_prompt' => $item->system_prompt] : []);
    }

    /**
     * @param  class-string<Model>  $class
     */
    private function uniqueSlug(string $class, string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;

        for ($suffix = 2; $class::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }

    /**
     * The admin of the latest audit entry per item.
     *
     * @return array<int, string>
     */
    private function lastEditors(string $type): array
    {
        $latest = AdminActivityLog::query()
            ->where('target_type', $type)
            ->whereNotNull('target_id')
            ->groupBy('target_id')
            ->selectRaw('MAX(id) AS id');

        return AdminActivityLog::query()
            ->whereIn('id', $latest)
            ->with('admin:id,name')
            ->get()
            ->mapWithKeys(fn (AdminActivityLog $log): array => [(int) $log->target_id => (string) $log->admin?->name])
            ->all();
    }
}
