<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Actions\HandleStripeEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;

/**
 * POST /stripe/webhook (HLD B3.2). No session or CSRF token: Stripe's signature is the only proof of
 * who sent it. Works during maintenance, so payments made just before it are not lost. 200 means
 * handled or ignored; Stripe retries anything else.
 */
class StripeWebhookController extends Controller
{
    private const string FAILURES = 'stripe-webhook:refused-in-a-row';

    public function __invoke(Request $request, HandleStripeEvent $handle): JsonResponse
    {
        $secret = (string) config('services.stripe.webhook_secret');

        // With an empty secret anyone could sign an event.
        if ($secret === '') {
            return response()->json(['message' => 'Webhook is not configured.'], 503);
        }

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (SignatureVerificationException|UnexpectedValueException $exception) {
            $this->reportRefusal($exception::class);

            return response()->json(['message' => 'Invalid webhook.'], 400);
        }

        Cache::forget(self::FAILURES);
        $handle->handle($event);

        return response()->json(['received' => true]);
    }

    /** One bad signature can be anyone; several in a row mean the webhook secret is wrong (HLD C7.5). */
    private function reportRefusal(string $reason): void
    {
        Cache::add(self::FAILURES, 0, now()->addDay());
        $failures = (int) Cache::increment(self::FAILURES);

        if ($failures >= (int) config('alerts.webhook_signature_failures')) {
            Log::critical('Stripe webhook signatures keep failing: check the webhook secret', ['reason' => $reason, 'failures' => $failures]);

            return;
        }

        Log::warning('Stripe webhook refused', ['reason' => $reason]);
    }
}
