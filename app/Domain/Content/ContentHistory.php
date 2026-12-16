<?php

namespace App\Domain\Content;

use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Content\Models\Content;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use stdClass;

/**
 * One user's Content History (HLD A6 U3, B4.1): every query starts from that user's rows, so
 * nothing here can reach another user's content. Template and tone come from the snapshots;
 * `available` says whether the user could still pick them today. Dates are inclusive UTC days.
 *
 * @phpstan-type Filters array{q: ?string, template: ?string, tone: ?string, from: ?string, to: ?string}
 */
class ContentHistory
{
    public const int PER_PAGE = 20;

    private const int SNIPPET_LENGTH = 200;

    /** Characters of `content_text` read for a snippet, so a list never loads whole articles. */
    private const int SNIPPET_SOURCE_LENGTH = 600;

    /** @var array{templates: list<int>, system: list<int>, custom: list<int>}|null */
    private ?array $available = null;

    /**
     * @param  Filters  $filters
     * @return LengthAwarePaginator<int, mixed>
     */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        // Rows carry a snippet only, never the full text: Copy fetches it on demand (D-050).
        return $this->filtered($user, $filters)
            ->select(['id', 'title', 'template_snapshot', 'tone_snapshot', 'language', 'created_at', 'updated_at'])
            ->selectRaw('SUBSTRING(content_text, 1, ?) AS snippet_source', [self::SNIPPET_SOURCE_LENGTH])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Content $content): array => $this->summary($user, $content, (string) $content->getAttribute('snippet_source')));
    }

    /**
     * The newest saved items for the Dashboard (HLD A6 U1).
     *
     * @return list<array<string, mixed>>
     */
    public function recent(User $user, int $limit = 5): array
    {
        return array_values(Content::query()
            ->where('user_id', $user->getKey())
            ->select(['id', 'title', 'template_snapshot', 'tone_snapshot', 'language', 'created_at', 'updated_at'])
            ->selectRaw('SUBSTRING(content_text, 1, ?) AS snippet_source', [self::SNIPPET_SOURCE_LENGTH])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Content $content): array => $this->summary($user, $content, (string) $content->getAttribute('snippet_source')))
            ->all());
    }

    /**
     * The full text for Copy (D-050), only through the owner-scoped show route.
     *
     * @return array{id: string, content_html: string, content_text: string}
     */
    public function full(Content $content): array
    {
        return ['id' => $content->id, 'content_html' => $content->content_html, 'content_text' => $content->content_text];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(User $user, Content $content): array
    {
        return [...$this->summary($user, $content, $content->content_text), 'content_html' => $content->content_html];
    }

    public function hasContent(User $user): bool
    {
        return Content::query()->where('user_id', $user->getKey())->exists();
    }

    /**
     * Filter choices from the user's own history, with the newest name of a renamed one. Two
     * grouped queries over the JSON paths (D-050): one row per (id, name) pair, never one per
     * content, and no snapshot is decoded in PHP.
     *
     * @return array{templates: list<array<string, mixed>>, tones: list<array<string, mixed>>}
     */
    public function options(User $user): array
    {
        $templates = [];
        $tones = [];

        foreach ($this->templateRows($user) as $row) {
            $templates[$row['id']] ??= [
                'value' => (string) $row['id'],
                'label' => $row['name'],
                'available' => $this->templateAvailable($user, ['id' => $row['id']]),
            ];
        }

        foreach ($this->toneRows($user) as $row) {
            $value = $row['type'].':'.$row['id'];
            $tones[$value] ??= [
                'value' => $value,
                'label' => $row['name'],
                'available' => $this->toneAvailable($user, ['type' => $row['type'], 'id' => $row['id']]),
            ];
        }

        $sort = fn (array $options): array => array_values((new Collection($options))->sortBy('label')->all());

        return ['templates' => $sort($templates), 'tones' => $sort($tones)];
    }

    /**
     * One row per (template id, name) pair, the most recently used first; rows without an id are
     * skipped, as before.
     *
     * @return list<array{id: int, name: string}>
     */
    private function templateRows(User $user): array
    {
        return array_values(Content::query()->toBase()
            ->where('user_id', $user->getKey())
            ->whereRaw("JSON_TYPE(JSON_EXTRACT(template_snapshot, '$.id')) IN ('INTEGER', 'UNSIGNED INTEGER', 'STRING')")
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(template_snapshot, '$.id')) AS option_id, JSON_UNQUOTE(JSON_EXTRACT(template_snapshot, '$.name')) AS option_name, MAX(created_at) AS last_used")
            ->groupByRaw("JSON_UNQUOTE(JSON_EXTRACT(template_snapshot, '$.id')), JSON_UNQUOTE(JSON_EXTRACT(template_snapshot, '$.name'))")
            ->orderByDesc('last_used')
            ->get()
            ->map(fn (stdClass $row): array => ['id' => (int) $row->option_id, 'name' => (string) $row->option_name])
            ->all());
    }

    /**
     * One row per (tone type, id, name), the most recently used first.
     *
     * @return list<array{type: string, id: int, name: string}>
     */
    private function toneRows(User $user): array
    {
        return array_values(Content::query()->toBase()
            ->where('user_id', $user->getKey())
            ->whereRaw("JSON_TYPE(JSON_EXTRACT(tone_snapshot, '$.id')) IN ('INTEGER', 'UNSIGNED INTEGER', 'STRING')")
            ->whereRaw("JSON_TYPE(JSON_EXTRACT(tone_snapshot, '$.type')) = 'STRING'")
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(tone_snapshot, '$.type')) AS option_type, JSON_UNQUOTE(JSON_EXTRACT(tone_snapshot, '$.id')) AS option_id, JSON_UNQUOTE(JSON_EXTRACT(tone_snapshot, '$.name')) AS option_name, MAX(created_at) AS last_used")
            ->groupByRaw("JSON_UNQUOTE(JSON_EXTRACT(tone_snapshot, '$.type')), JSON_UNQUOTE(JSON_EXTRACT(tone_snapshot, '$.id')), JSON_UNQUOTE(JSON_EXTRACT(tone_snapshot, '$.name'))")
            ->orderByDesc('last_used')
            ->get()
            ->map(fn (stdClass $row): array => ['type' => (string) $row->option_type, 'id' => (int) $row->option_id, 'name' => (string) $row->option_name])
            ->all());
    }

    /**
     * @param  Filters  $filters
     * @return Builder<Content>
     */
    private function filtered(User $user, array $filters): Builder
    {
        $query = Content::query()->where('user_id', $user->getKey());

        if ($filters['q'] !== null) {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn (Builder $search) => $search->where('title', 'like', $like)->orWhere('content_text', 'like', $like));
        }

        if ($filters['template'] !== null) {
            $query->where('template_snapshot->id', (int) $filters['template']);
        }

        if ($filters['tone'] !== null) {
            [$type, $id] = array_pad(explode(':', $filters['tone'], 2), 2, '0');
            $query->where('tone_snapshot->type', $type)->where('tone_snapshot->id', (int) $id);
        }

        if ($filters['from'] !== null) {
            $query->where('created_at', '>=', CarbonImmutable::parse($filters['from'], 'UTC')->startOfDay());
        }

        if ($filters['to'] !== null) {
            $query->where('created_at', '<', CarbonImmutable::parse($filters['to'], 'UTC')->addDay()->startOfDay());
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(User $user, Content $content, string $snippetSource): array
    {
        $template = $content->template_snapshot;
        $tone = $content->tone_snapshot;

        return [
            'id' => $content->id,
            'title' => $content->title,
            'template' => [
                'name' => (string) ($template['name'] ?? ''),
                'icon' => (string) ($template['icon'] ?? ''),
                'category' => (string) ($template['category'] ?? ''),
                'available' => $this->templateAvailable($user, $template),
            ],
            'tone' => [
                'name' => (string) ($tone['name'] ?? ''),
                'type' => (string) ($tone['type'] ?? 'system'),
                'available' => $this->toneAvailable($user, $tone),
            ],
            'language' => $content->language,
            'snippet' => Str::limit(Str::squish($snippetSource), self::SNIPPET_LENGTH),
            'created_at' => $content->created_at?->toJSON(),
            'updated_at' => $content->updated_at?->toJSON(),
        ];
    }

    /** @param array<string, mixed> $template */
    private function templateAvailable(User $user, array $template): bool
    {
        return in_array(isset($template['id']) ? (int) $template['id'] : null, $this->availableIds($user)['templates'], true);
    }

    /** @param array<string, mixed> $tone */
    private function toneAvailable(User $user, array $tone): bool
    {
        $type = ($tone['type'] ?? null) === 'custom' ? 'custom' : 'system';

        return in_array(isset($tone['id']) ? (int) $tone['id'] : null, $this->availableIds($user)[$type], true);
    }

    /**
     * @return array{templates: list<int>, system: list<int>, custom: list<int>}
     */
    private function availableIds(User $user): array
    {
        return $this->available ??= [
            'templates' => array_values(Template::query()
                ->where('is_active', true)
                ->whereHas('category', fn (Builder $category) => $category->where('is_active', true))
                ->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()),
            'system' => array_values(SystemTone::query()->where('is_active', true)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()),
            'custom' => array_values(CustomTone::query()->where('user_id', $user->getKey())->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()),
        ];
    }
}
