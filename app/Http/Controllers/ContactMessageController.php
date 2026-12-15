<?php

namespace App\Http\Controllers;

use App\Domain\Support\Actions\StoreContactMessage;
use App\Http\Requests\ContactMessageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ContactMessageController extends Controller
{
    private const string SENT = "Message sent. Thanks — we'll reply to your email.";

    /**
     * Stores the message, or silently drops it when it looks automated. The landing page sends a
     * plain JSON request and gets JSON back; any other request is redirected with a toast.
     */
    public function store(ContactMessageRequest $request, StoreContactMessage $store): RedirectResponse|JsonResponse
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

        if ($request->wantsJson() && ! $request->hasHeader('X-Inertia')) {
            return response()->json(['message' => self::SENT]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => self::SENT]);

        return back();
    }
}
