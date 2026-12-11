<?php

namespace App\Http\Controllers;

use App\Domain\Admin\SettingsRepository;
use App\Domain\Content\ContentHistory;
use App\Domain\Content\ContentSanitizer;
use App\Domain\Content\DeleteContent;
use App\Domain\Content\HtmlToText;
use App\Domain\Content\Models\Content;
use App\Http\Requests\ContentIndexRequest;
use App\Http\Requests\UpdateContentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Saved content (HLD A6 U3, U3a, B4). Owner only: every lookup is scoped to the signed-in user,
 * so anyone else, admins included, gets 404 (B4.1, G-9). During maintenance ordinary users can
 * read, copy and export but not save or delete (HLD A2).
 */
class ContentController extends Controller
{
    public function index(ContentIndexRequest $request, ContentHistory $history): InertiaResponse
    {
        $user = $request->user();
        $filters = $request->filters();

        return Inertia::render('user/ContentHistory', [
            'contents' => fn () => $history->paginate($user, $filters),
            'filters' => $filters,
            'options' => fn () => $history->options($user),
            'hasContent' => fn () => $history->hasContent($user),
        ]);
    }

    /**
     * The detail page, or for a plain JSON request (Copy in Content History, D-050) only the full
     * text. Same owner-scoped lookup either way; `Vary: Accept` keeps the two answers apart in
     * the browser cache, and the JSON is never stored.
     */
    public function show(Request $request, string $content, ContentHistory $history): InertiaResponse|JsonResponse
    {
        $found = $this->owned($request, $content);

        if ($request->wantsJson() && ! $request->hasHeader('X-Inertia')) {
            return response()->json($history->full($found))->withHeaders([
                'Cache-Control' => 'no-store, private',
                'Vary' => 'Accept',
            ]);
        }

        return Inertia::render('user/ContentDetail', [
            'content' => $history->detail($request->user(), $found),
        ]);
    }

    /** In place, no versions, no credits (HLD B4.2, G-28). */
    public function update(UpdateContentRequest $request, string $content, ContentSanitizer $sanitizer, HtmlToText $toText, SettingsRepository $settings): JsonResponse
    {
        $found = $this->owned($request, $content);

        if ($blocked = $this->readOnly($request, $settings)) {
            return $blocked;
        }

        $html = $sanitizer->clean($request->string('content_html')->value());
        $text = $toText->convert($html);

        if ($text === '') {
            throw ValidationException::withMessages(['content_html' => 'There is no text to save.']);
        }

        $found->update(['content_html' => $html, 'content_text' => $text]);

        return response()->json(['content_html' => $found->content_html, 'updated_at' => $found->updated_at?->toJSON()]);
    }

    /** Built on demand from the stored HTML; nothing is written on the server (HLD B4.3). */
    public function export(Request $request, string $content, HtmlToText $toText): StreamedResponse
    {
        $found = $this->owned($request, $content);
        // A title of symbols only has no slug; the date still tells files apart.
        $slug = Str::slug(Str::limit($found->title, 60, '')) ?: 'content';
        $text = $toText->convert($found->content_html, headingMarkers: true)."\n";

        return response()->streamDownload(
            function () use ($text): void {
                echo $text;
            },
            $slug.'-'.$found->created_at?->format('Y-m-d').'.txt',
            ['Content-Type' => 'text/plain; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function destroy(Request $request, string $content, DeleteContent $delete, SettingsRepository $settings): JsonResponse|Response
    {
        $found = $this->owned($request, $content);

        if ($blocked = $this->readOnly($request, $settings)) {
            return $blocked;
        }

        $delete->handle($found);

        return response()->noContent();
    }

    private function owned(Request $request, string $contentId): Content
    {
        return Content::query()->whereKey($contentId)->where('user_id', $request->user()->getKey())->firstOrFail();
    }

    private function readOnly(Request $request, SettingsRepository $settings): ?JsonResponse
    {
        $maintenance = $settings->group('maintenance');

        if (! filter_var($maintenance['enabled'], FILTER_VALIDATE_BOOL) || $request->user()->isSuperAdmin()) {
            return null;
        }

        return response()->json(['code' => 'maintenance', 'message' => (string) $maintenance['message']], 423);
    }
}
