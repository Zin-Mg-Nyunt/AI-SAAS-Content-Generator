<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Admin\SettingsRepository;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'pendingEmailChange' => $this->pendingEmailChange($request),
        ]);
    }

    /**
     * Update the user's name. The email changes only through a confirmed request (HLD B1.3).
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    /**
     * Deletes the user's own account (HLD B1.4) through the same DeleteAccount process an admin
     * uses. A superadmin has no Delete Account option; ordinary users can't delete during
     * maintenance (read-only, B5.7).
     */
    public function destroy(ProfileDeleteRequest $request, DeleteAccount $deleteAccount, SettingsRepository $settings): RedirectResponse
    {
        $user = $request->user();

        abort_if($user->isSuperAdmin(), 403);

        $maintenance = $settings->group('maintenance');

        if (filter_var($maintenance['enabled'], FILTER_VALIDATE_BOOL)) {
            throw ValidationException::withMessages(['password' => (string) $maintenance['message']]);
        }

        $deleteAccount->handle($user);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your account was deleted.']);

        return redirect('/');
    }

    /**
     * @return array{email: string, expires_at: string}|null
     */
    private function pendingEmailChange(Request $request): ?array
    {
        $pending = $request->user()->emailChangeRequest;

        if ($pending === null || $pending->isExpired()) {
            return null;
        }

        return ['email' => $pending->new_email, 'expires_at' => $pending->expires_at->toIso8601String()];
    }
}
