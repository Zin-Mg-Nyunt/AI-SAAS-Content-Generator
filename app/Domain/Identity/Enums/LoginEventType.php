<?php

namespace App\Domain\Identity\Enums;

/** What a login_events row records (HLD C2, Account Activity tab). */
enum LoginEventType: string
{
    case Login = 'login';
    case Failed = 'failed';
    case Logout = 'logout';
    case Google = 'google';
}
