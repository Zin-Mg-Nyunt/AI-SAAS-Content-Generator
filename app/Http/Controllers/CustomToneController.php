<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\ManageCustomTones;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\UserToneCache;
use App\Http\Requests\CustomToneRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** My Tones (HLD U4): a user's own tones, never visible to admins. */
class CustomToneController extends Controller
{
    public function index(Request $request, UserToneCache $tones): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('user/Tones', [
            'systemTones' => SystemTone::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'description'])
                ->map(fn (SystemTone $tone): array => [
                    'id' => $tone->id,
                    'name' => $tone->name,
                    'description' => $tone->description,
                ])->all(),
            'customTones' => $tones->get($user),
            'limits' => CustomToneRequest::limits(),
        ]);
    }

    public function store(CustomToneRequest $request, ManageCustomTones $tones): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $tones->create($user, $this->data($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tone created.']);

        return back();
    }

    public function update(CustomToneRequest $request, ManageCustomTones $tones, int $tone): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $tones->update($user, $tone, $this->data($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tone updated.']);

        return back();
    }

    public function destroy(Request $request, ManageCustomTones $tones, int $tone): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $tones->delete($user, $tone);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tone deleted.']);

        return back();
    }

    /**
     * @return array{name: string, description: string|null, sample_content: string}
     */
    private function data(CustomToneRequest $request): array
    {
        return [
            'name' => $request->string('name')->toString(),
            'description' => $request->filled('description') ? $request->string('description')->toString() : null,
            'sample_content' => $request->string('sample_content')->toString(),
        ];
    }
}
