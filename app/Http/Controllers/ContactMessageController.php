<?php

namespace App\Http\Controllers;

use App\Domain\Support\Actions\StoreContactMessage;
use App\Http\Requests\ContactMessageRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ContactMessageController extends Controller
{
    public function store(ContactMessageRequest $request, StoreContactMessage $store): RedirectResponse
    {
        $isAutomated = $store->isAutomated(
            $request->input('website'),
            $request->input('started_at'),
        );

        if (! $isAutomated) {
            $store->handle(
                $request->string('name')->toString(),
                $request->string('email')->toString(),
                $request->string('subject')->toString(),
                $request->string('message')->toString(),
                (string) $request->ip(),
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Message sent. Thanks — we'll reply to your email."]);

        return back();
    }
}
