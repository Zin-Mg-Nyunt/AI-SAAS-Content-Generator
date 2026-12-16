<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Actions\DeleteOwnAccount;
use App\Domain\Identity\GoogleIntent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends Controller
{
    /**
     * Update the user's name. The email changes only through a confirmed request (HLD B1.3).
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return redirect(SettingsPageController::url('profile'));
    }

    /**
     * Deletes the user's own account (HLD B1.4) through the same DeleteAccount process an admin
     * uses. A superadmin has no Delete Account option (the request refuses with 403); ordinary
     * users can't delete during maintenance (read-only, B5.7). A password user confirms with the
     * current password here; a Google-only user is sent to Google (`prompt=login`) and the
     * callback finishes the deletion once the same linked Google account comes back within
     * 5 minutes (D-041).
     */
    public function destroy(ProfileDeleteRequest $request, DeleteOwnAccount $deleteOwnAccount): Response
    {
        /** @var User $user */
        $user = $request->user();
        $field = $user->password === null ? 'confirmation' : 'password';

        if (($message = $deleteOwnAccount->blockedMessage()) !== null) {
            throw ValidationException::withMessages([$field => $message]);
        }

        if ($user->password !== null) {
            return $deleteOwnAccount->handle($request, $user);
        }

        if (! $user->socialAccounts()->where('provider', 'google')->exists()) {
            throw ValidationException::withMessages(['confirmation' => 'Set a password first, then delete the account with it.']);
        }

        GoogleIntent::start($request->session(), $user, GoogleIntent::DELETE, 'delete-account');

        /** @var GoogleProvider $google */
        $google = Socialite::driver('google');

        return Inertia::location($google->with(['prompt' => 'login'])->redirect());
    }
}
