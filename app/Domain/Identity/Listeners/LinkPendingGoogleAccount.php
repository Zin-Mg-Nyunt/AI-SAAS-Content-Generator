<?php

namespace App\Domain\Identity\Listeners;

use App\Domain\Identity\Actions\LinkGoogleAccount;
use App\Domain\Identity\PendingGoogleLink;
use App\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * Finishes the Google link (HLD B1.2): when the owner of the matching account logs in after
 * proving the account password in this browser session, the waiting Google account is linked.
 */
class LinkPendingGoogleAccount
{
    public function __construct(private LinkGoogleAccount $link) {}

    public function handle(Login $event): void
    {
        if (! $event->user instanceof User || ! request()->hasSession()) {
            return;
        }

        $pending = PendingGoogleLink::takeProven(request()->session(), $event->user);

        if ($pending !== null && $this->link->handle($event->user, $pending['provider_user_id'], $pending['email'])) {
            request()->session()->flash('status', 'google-linked');
        }
    }
}
