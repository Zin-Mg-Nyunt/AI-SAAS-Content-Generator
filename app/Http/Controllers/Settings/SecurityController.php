<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Actions\RevokeUserSessions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SecurityController extends Controller
{
    public function __construct(private RevokeUserSessions $revokeSessions) {}

    /**
     * Update the user's password. Every other session ends, and a remember-me cookie stops
     * working; this browser stays signed in (HLD B1.3, D-044).
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password,
        ]);

        $this->revokeSessions->handle($request->user(), $request->session()->getId());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }
}
