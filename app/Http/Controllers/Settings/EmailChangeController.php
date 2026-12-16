<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Actions\ConfirmEmailChange;
use App\Domain\Identity\Actions\RequestEmailChange;
use App\Domain\Identity\Exceptions\EmailChangeException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\EmailChangeRequestRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Email change (HLD B1.3, D-044): request, resend, cancel, and confirm from the emailed link. */
class EmailChangeController extends Controller
{
    private const string SENT_MESSAGE = 'We sent a confirmation link to the new address. It works for 60 minutes.';

    public function store(EmailChangeRequestRequest $request, RequestEmailChange $change): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $change->handle($user, $request->string('new_email')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => self::SENT_MESSAGE]);

        return back();
    }

    public function resend(Request $request, RequestEmailChange $change): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pending = $user->emailChangeRequest;

        if ($pending === null) {
            return back()->withErrors(['new_email' => 'There is no pending email change.']);
        }

        $change->handle($user, $pending->new_email);

        Inertia::flash('toast', ['type' => 'success', 'message' => self::SENT_MESSAGE]);

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->emailChangeRequest()->delete();

        Inertia::flash('toast', ['type' => 'info', 'message' => 'Email change cancelled.']);

        return back();
    }

    /**
     * The page the emailed link opens (GET). It only checks the link and shows what will change; it
     * never changes the account or uses the token, so an email scanner that follows the link
     * confirms nothing. Open to anyone holding the link and exempt from maintenance mode.
     * The page is not cached and sends no Referer, because the token is in its URL.
     */
    public function show(Request $request, string $token, ConfirmEmailChange $confirm): SymfonyResponse
    {
        try {
            $pending = $confirm->preview($token);

            $props = [
                'valid' => true,
                'newEmail' => $pending->new_email,
                'expiresAt' => $pending->expires_at->toIso8601String(),
            ];
        } catch (EmailChangeException $exception) {
            $props = ['valid' => false, 'message' => $exception->getMessage()];
        }

        $response = Inertia::render('auth/ConfirmEmailChange', $props)->toResponse($request);
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * Applies the change after the person presses Confirm (POST, CSRF protected, one use).
     * Exempt from maintenance mode, like the page.
     */
    public function confirm(Request $request, string $token, ConfirmEmailChange $confirm): RedirectResponse
    {
        $destination = $request->user() !== null ? SettingsPageController::url('email') : route('login');

        try {
            $result = $confirm->handle($token, $request->session()->getId());
        } catch (EmailChangeException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return redirect($destination);
        }

        if ($result->verification !== null) {
            $result->verification->flash();
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Email address updated.']);
        }

        return redirect($destination);
    }
}
