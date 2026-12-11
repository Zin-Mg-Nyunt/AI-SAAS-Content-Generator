<?php

namespace App\Dev\Mock;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Props for the Content History preview (shape: ContentHistoryPageProps in
 * resources/js/types/pages/content.ts). Search and filters work on the mock
 * list like the Stage D query will (B4.1): case-insensitive match on the
 * prompt and the text, template, tone and date range (inclusive, UTC days),
 * newest first, 20 per page. States follow the design (User_Application_Page
 * PDF 1, p16–p19). Preview-only.
 */
final class MockContentHistory
{
    public const array STATES = ['default', 'empty', 'no-results'];

    public const int PER_PAGE = 20;

    /**
     * @return array<string, mixed>
     */
    public static function props(Request $request): array
    {
        $state = in_array($request->query('state'), self::STATES, true) ? (string) $request->query('state') : 'default';
        $all = $state === 'empty' ? [] : array_map(MockContent::listItem(...), MockContent::items());

        // "no-results" opens with the design's search (p18) unless the URL already has filters.
        $filters = $state === 'no-results' && ! self::hasFilterQuery($request)
            ? ['q' => 'eid sale', 'template' => 'promotional-email', 'tone' => null, 'from' => null, 'to' => null]
            : self::filters($request);

        // Search reads the full text; the rows sent to the page never carry it (D-050).
        $matching = array_values(array_map(
            fn (array $item): array => array_diff_key($item, array_flip(['content_html', 'content_text'])),
            array_filter($all, fn (array $item): bool => self::matches($item, $filters)),
        ));

        return [
            'contents' => MockPaginator::paginate($matching, $request, self::PER_PAGE),
            'filters' => $filters,
            'options' => self::options(MockContent::items()),
            'hasContent' => $all !== [],
        ];
    }

    /**
     * @return array{q: ?string, template: ?string, tone: ?string, from: ?string, to: ?string}
     */
    private static function filters(Request $request): array
    {
        $value = fn (string $key): ?string => is_string($request->query($key)) && trim((string) $request->query($key)) !== ''
            ? trim((string) $request->query($key))
            : null;
        $date = fn (string $key): ?string => ($day = $value($key)) !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 ? $day : null;

        return [
            'q' => $value('q'),
            'template' => $value('template'),
            'tone' => $value('tone'),
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    private static function hasFilterQuery(Request $request): bool
    {
        foreach (['q', 'template', 'tone', 'from', 'to'] as $key) {
            if ($request->query($key) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array{q: ?string, template: ?string, tone: ?string, from: ?string, to: ?string}  $filters
     */
    private static function matches(array $item, array $filters): bool
    {
        if ($filters['q'] !== null) {
            $needle = mb_strtolower($filters['q']);
            $haystack = mb_strtolower($item['title'].' '.$item['content_text']);

            if (! str_contains($haystack, $needle)) {
                return false;
            }
        }

        if ($filters['template'] !== null && Str::slug($item['template']['name']) !== $filters['template']) {
            return false;
        }

        if ($filters['tone'] !== null && self::toneValue($item['tone']) !== $filters['tone']) {
            return false;
        }

        $day = substr($item['created_at'], 0, 10);

        if ($filters['from'] !== null && $day < $filters['from']) {
            return false;
        }

        return $filters['to'] === null || $day <= $filters['to'];
    }

    /**
     * Filter options from the user's own history, with snapshot names for
     * deleted templates and tones (B4.1). Stage D: template ids and tone ids.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array{templates: list<array<string, mixed>>, tones: list<array<string, mixed>>}
     */
    private static function options(array $items): array
    {
        $templates = [];
        $tones = [];

        foreach ($items as $item) {
            $templates[Str::slug($item['template']['name'])] = [
                'value' => Str::slug($item['template']['name']),
                'label' => $item['template']['name'],
                'available' => $item['template']['available'],
            ];
            $tones[self::toneValue($item['tone'])] = [
                'value' => self::toneValue($item['tone']),
                'label' => $item['tone']['name'],
                'available' => $item['tone']['available'],
            ];
        }

        $byLabel = fn (array $a, array $b): int => strcmp($a['label'], $b['label']);
        usort($templates, $byLabel);
        usort($tones, $byLabel);

        return ['templates' => array_values($templates), 'tones' => array_values($tones)];
    }

    /**
     * @param  array{name: string, type: string, available: bool}  $tone
     */
    private static function toneValue(array $tone): string
    {
        return $tone['type'].':'.Str::slug($tone['name']);
    }
}
