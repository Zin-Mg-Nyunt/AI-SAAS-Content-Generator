<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;

/**
 * "Set a password" for a Google-only user (HLD B1.3, U6): sends the standard reset email to the
 * account email; the reset page then sets the first local password.
 */
class PasswordSetupController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->password !== null) {
            return back()->withErrors(['password' => 'This account already has a password.']);
        }

        Password::sendResetLink(['email' => $user->email]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "We sent a link to {$user->email} to set your password."]);

        return back();
    }
}
