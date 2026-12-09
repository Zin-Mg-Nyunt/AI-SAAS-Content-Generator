<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

/** Theme preference (HLD A4 section 10, U6): saved on the user and in the `appearance` cookie. */
class AppearanceController extends Controller
{
    /** @var list<string> */
    public const array THEMES = ['light', 'dark', 'system'];

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate(['theme' => ['required', 'string', Rule::in(self::THEMES)]]);

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['theme' => $validated['theme']])->save();

        // Not encrypted and readable by the page script, so the theme applies before first paint.
        Cookie::queue(cookie('appearance', $validated['theme'], 60 * 24 * 365, httpOnly: false));

        return back();
    }
}
