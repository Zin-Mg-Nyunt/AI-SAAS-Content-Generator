<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Actions\VerifyEmailAddress;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Laravel\Fortify\Http\Controllers\VerifyEmailController as FortifyVerifyEmailController;
use Laravel\Fortify\Http\Requests\VerifyEmailRequest;

/**
 * Replaces Fortify's handler for `verification.verify` (same route, name and middleware:
 * auth, signed, throttle), so the email and the signup bonus are settled in one transaction
 * (HLD B1.1, D-042). Bound in FortifyServiceProvider.
 */
class VerifyEmailController extends FortifyVerifyEmailController
{
    public function __construct(private VerifyEmailAddress $verifyEmail) {}

    public function __invoke(VerifyEmailRequest $request)
    {
        $this->verifyEmail->handle($request->user())->flash();

        return app(VerifyEmailResponse::class);
    }
}
