<?php

namespace App\Http\Responses;

use App\Models\User;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/** After login: the intended URL, else /admin for a superadmin and /dashboard for a user (HLD A5). */
class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        /** @var User $user */
        $user = $request->user();

        return redirect()->intended($user->isSuperAdmin() ? '/admin' : config('fortify.home'));
    }
}
