<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The forgot-password answer is the same whether or not the account exists, so it never
 * reveals which emails are registered (HLD A5).
 */
class PasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public const string MESSAGE = "If an account exists, we've sent a link.";

    public function __construct(protected string $status = '') {}

    public function toResponse($request): Response
    {
        return $request->wantsJson()
            ? response()->json(['message' => self::MESSAGE])
            : back()->with('status', self::MESSAGE);
    }
}
