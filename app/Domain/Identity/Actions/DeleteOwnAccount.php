<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Admin\SettingsRepository;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/**
 * The end of a user's own deletion (HLD B1.4), after the caller checked how the user confirmed
 * (password, or a fresh Google sign-in for a Google-only user): refused during maintenance
 * (read-only), otherwise the shared DeleteAccount process, then sign-out and the landing page.
 */
class DeleteOwnAccount
{
    public function __construct(private DeleteAccount $deleteAccount, private SettingsRepository $settings) {}

    /** The maintenance message while deletion is blocked, otherwise null. */
    public function blockedMessage(): ?string
    {
        $maintenance = $this->settings->group('maintenance');

        return filter_var($maintenance['enabled'], FILTER_VALIDATE_BOOL) ? (string) $maintenance['message'] : null;
    }

    public function handle(Request $request, User $user): RedirectResponse
    {
        $this->deleteAccount->handle($user);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your account was deleted.']);

        return redirect('/');
    }
}
